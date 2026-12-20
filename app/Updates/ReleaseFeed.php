<?php

namespace App\Updates;

use App\Packages\PackageException;
use App\Store\RegistryRelease;
use App\Store\Signature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The list of ZeeMS releases (see docs/UPDATES.md), read from an https://
 * address or a file on the server. A copy is kept on disk and fetched again
 * when it is older than a day, or when an administrator asks.
 */
class ReleaseFeed
{
    public const SCHEMA = 1;

    /** @var array{fetched_at: int, url: string, data: array<string, mixed>}|false|null */
    private array|false|null $cache = null;

    /** @var list<RegistryRelease>|null Newest first. */
    private ?array $releases = null;

    /** Why the feed could not be fetched, when an old copy is used instead. */
    private ?string $error = null;

    /** @param  list<string>  $publicKeys */
    public function __construct(
        public readonly string $url,
        public readonly array $publicKeys,
        private readonly string $cachePath,
        private readonly int $maxAgeHours = 24,
        private readonly int $maxDownloadKb = 204800,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            trim((string) config('zeems.updates.feed')),
            (array) config('zeems.updates.public_keys'),
            (string) config('zeems.updates.cache_path'),
            (int) config('zeems.updates.max_age_hours', 24),
            (int) config('zeems.updates.max_download_kb', 204800),
        );
    }

    /** Why releases cannot be read, or null. */
    public function problem(): ?string
    {
        return match (true) {
            $this->url === '' => __('admin.updates.errors.no_feed'),
            array_filter($this->publicKeys, [Signature::class, 'isPublicKey']) === [] => __('admin.updates.errors.no_keys'),
            ! $this->isLocal() && ! $this->isSafeUrl($this->url) => __('admin.updates.errors.insecure', ['url' => $this->url]),
            default => null,
        };
    }

    /**
     * Every release, newest first. Fetches the feed when the copy on disk is
     * missing or old.
     *
     * @return list<RegistryRelease>
     */
    public function releases(): array
    {
        if ($this->releases !== null) {
            return $this->releases;
        }

        if ($this->problem()) {
            return $this->releases = [];
        }

        if ($this->isStale()) {
            try {
                $this->refresh();
            } catch (PackageException $e) {
                if (! $this->cached()) {
                    throw $e;
                }

                $this->error = $e->getMessage();
            }
        }

        return $this->releases ??= $this->parse($this->cached()['data'] ?? []);
    }

    /**
     * The releases in the copy on disk, without going online. For the menu
     * and the dashboard.
     *
     * @return list<RegistryRelease>
     */
    public function cachedReleases(): array
    {
        if ($this->releases !== null) {
            return $this->releases;
        }

        $cached = $this->problem() ? null : $this->cached();

        return $cached ? $this->releases = $this->parse($cached['data']) : [];
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function fetchedAt(): ?Carbon
    {
        $cached = $this->cached();

        return $cached ? Carbon::createFromTimestamp($cached['fetched_at']) : null;
    }

    public function isStale(): bool
    {
        if ($this->isLocal() && $this->cache === null) {
            return true;
        }

        $fetched = $this->fetchedAt();

        return $fetched === null || $fetched->lt(now()->subHours($this->maxAgeHours));
    }

    /**
     * Fetch the feed and keep a copy on disk.
     *
     * @throws PackageException when it cannot be fetched or read.
     */
    public function refresh(): void
    {
        if ($problem = $this->problem()) {
            throw new PackageException($problem);
        }

        $data = json_decode($this->fetch(), true);

        if (! is_array($data) || ! is_array($data['releases'] ?? null)) {
            throw new PackageException(__('admin.updates.errors.bad_feed', ['url' => $this->url]));
        }

        if ((int) ($data['schema'] ?? 1) > self::SCHEMA) {
            throw new PackageException(__('admin.updates.errors.newer_schema'));
        }

        $this->error = null;
        $this->cache = ['fetched_at' => now()->getTimestamp(), 'url' => $this->url, 'data' => $data];
        $this->releases = null;

        File::ensureDirectoryExists(dirname($this->cachePath));
        File::put($this->cachePath, json_encode($this->cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Download a release to a temporary file and check its SHA-256 and
     * signature. The caller deletes the file.
     */
    public function download(RegistryRelease $release): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zeems-update-');

        try {
            if (preg_match('~^https?://~i', $release->download)) {
                try {
                    $response = Http::timeout(300)->withOptions(['sink' => $path])->get($release->download);
                } catch (ConnectionException $e) {
                    throw new PackageException(__('admin.updates.errors.download_failed', ['error' => $e->getMessage()]));
                }

                if (! $response->successful()) {
                    throw new PackageException(__('admin.updates.errors.download_failed', ['error' => 'HTTP '.$response->status()]));
                }

                // A faked response in tests is not written to the sink.
                if (filesize($path) === 0 && $response->body() !== '') {
                    file_put_contents($path, $response->body());
                }
            } elseif ($this->isLocal() && is_file($release->download)) {
                copy($release->download, $path);
            } else {
                throw new PackageException(__('admin.updates.errors.download_failed', ['error' => $release->download]));
            }

            clearstatcache(true, $path);
            if (filesize($path) > $this->maxDownloadKb * 1024) {
                throw new PackageException(__('admin.updates.errors.too_large'));
            }

            if (! hash_equals($release->sha256, hash_file('sha256', $path))) {
                throw new PackageException(__('admin.updates.errors.checksum'));
            }

            if (! Signature::verify(Signature::coreMessage($release->version, $release->sha256), $release->signature, $this->publicKeys)) {
                throw new PackageException(__('admin.updates.errors.signature'));
            }

            return $path;
        } catch (Throwable $e) {
            @unlink($path);

            throw $e instanceof PackageException ? $e : new PackageException(__('admin.updates.errors.download_failed', ['error' => $e->getMessage()]), previous: $e);
        }
    }

    public function isLocal(): bool
    {
        return $this->url !== '' && ! preg_match('~^[a-z][a-z0-9+.-]*://~i', $this->url);
    }

    /** An address in the feed made absolute: web addresses as they are, others relative to the feed. */
    private function resolve(string $address): ?string
    {
        $address = trim($address);

        if (preg_match('~^https?://~i', $address)) {
            return $this->isSafeUrl($address) ? $address : null;
        }

        if ($address === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $address) || str_starts_with($address, '/') || preg_match('~(^|/)\.\.(/|$)~', $address)) {
            return null;
        }

        if ($this->isLocal()) {
            return dirname($this->url).'/'.$address;
        }

        $base = preg_replace('~[?#].*$~', '', $this->url);

        return substr($base, 0, strrpos($base, '/') + 1).$address;
    }

    /** https://, or http:// on this machine only. */
    private function isSafeUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host !== '' && ($scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)));
    }

    private function fetch(): string
    {
        if ($this->isLocal()) {
            $contents = is_file($this->url) ? @file_get_contents($this->url) : false;

            if ($contents === false) {
                throw new PackageException(__('admin.updates.errors.fetch_failed', ['url' => $this->url, 'error' => 'file not found']));
            }

            return $contents;
        }

        try {
            $response = Http::timeout(20)->acceptJson()->get($this->url);
        } catch (ConnectionException $e) {
            throw new PackageException(__('admin.updates.errors.fetch_failed', ['url' => $this->url, 'error' => $e->getMessage()]));
        }

        if (! $response->successful()) {
            throw new PackageException(__('admin.updates.errors.fetch_failed', ['url' => $this->url, 'error' => 'HTTP '.$response->status()]));
        }

        return $response->body();
    }

    /** @return array{fetched_at: int, url: string, data: array<string, mixed>}|null */
    private function cached(): ?array
    {
        if ($this->cache === null) {
            $data = is_file($this->cachePath) ? json_decode((string) file_get_contents($this->cachePath), true) : null;

            $this->cache = is_array($data) && ($data['url'] ?? null) === $this->url && is_array($data['data'] ?? null) && is_int($data['fetched_at'] ?? null)
                ? $data : false;
        }

        return $this->cache ?: null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<RegistryRelease>
     */
    private function parse(array $data): array
    {
        $releases = [];

        foreach ((array) ($data['releases'] ?? []) as $item) {
            if (is_array($item) && ($release = RegistryRelease::fromArray($item, fn ($address) => $this->resolve($address)))) {
                $releases[$release->version] = $release;
            }
        }

        uksort($releases, fn ($a, $b) => version_compare($b, $a));

        return array_values($releases);
    }
}
