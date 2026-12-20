<?php

namespace App\Store;

use App\Packages\PackageException;
use App\Packages\PackageType;
use App\Packages\Requirements;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The store's registry: a JSON index of plugins and themes (see
 * docs/STORE.md), read from an https:// address or a file on the server.
 * A copy is kept on disk and fetched again when it is older than a day, or
 * when an administrator asks.
 */
class Registry
{
    public const SCHEMA = 1;

    /** @var array{fetched_at: int, url: string, data: array<string, mixed>}|false|null */
    private array|false|null $cache = null;

    /** @var array<string, RegistryPackage>|null */
    private ?array $packages = null;

    /** Why the registry could not be fetched, when an old copy is used instead. */
    private ?string $error = null;

    /** @param  list<string>  $publicKeys */
    public function __construct(
        public readonly string $url,
        public readonly array $publicKeys,
        private readonly string $cachePath,
        private readonly int $maxAgeHours = 24,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            trim((string) config('zeems.store.registry')),
            (array) config('zeems.store.public_keys'),
            (string) config('zeems.store.cache_path'),
            (int) config('zeems.store.max_age_hours', 24),
        );
    }

    public function enabled(): bool
    {
        return (bool) config('zeems.store.enabled', true);
    }

    /** Why the store cannot be used, or null. */
    public function problem(): ?string
    {
        return match (true) {
            ! $this->enabled() => __('admin.store.errors.disabled'),
            $this->url === '' => __('admin.store.errors.no_registry'),
            array_filter($this->publicKeys, [Signature::class, 'isPublicKey']) === [] => __('admin.store.errors.no_keys'),
            ! $this->isLocal() && ! $this->isSafeUrl($this->url) => __('admin.store.errors.insecure', ['url' => $this->url]),
            default => null,
        };
    }

    /**
     * Every package in the registry, by "type:slug". Fetches the registry
     * when the copy on disk is missing or old.
     *
     * @return array<string, RegistryPackage>
     */
    public function packages(): array
    {
        if ($this->packages !== null) {
            return $this->packages;
        }

        if ($this->problem()) {
            return $this->packages = [];
        }

        if ($this->isStale()) {
            try {
                $this->refresh();
            } catch (PackageException $e) {
                // An old copy is better than none.
                if (! $this->cached()) {
                    throw $e;
                }

                $this->error = $e->getMessage();
            }
        }

        return $this->packages ??= $this->parse($this->cached()['data'] ?? []);
    }

    /**
     * The packages from the copy on disk, without going online. For badges
     * and counts on every admin page.
     *
     * @return array<string, RegistryPackage>
     */
    public function cachedPackages(): array
    {
        if ($this->packages !== null) {
            return $this->packages;
        }

        $cached = $this->problem() ? null : $this->cached();

        return $cached ? $this->packages = $this->parse($cached['data']) : [];
    }

    public function find(PackageType $type, string $slug): ?RegistryPackage
    {
        return $this->packages()[$type->value.':'.$slug] ?? null;
    }

    /**
     * Categories used by packages, with their names.
     *
     * @return array<string, string>
     */
    public function categories(): array
    {
        $names = (array) ($this->cached()['data']['categories'] ?? []);
        $used = [];

        foreach ($this->packages() as $package) {
            foreach ($package->categories() as $category) {
                $name = $names[$category] ?? null;
                $used[$category] = is_string($name) || is_array($name) ? Requirements::localized($name) : ucfirst(str_replace('-', ' ', $category));
            }
        }

        asort($used, SORT_NATURAL | SORT_FLAG_CASE);

        return $used;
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
        // A file on the server is cheap to read: always use the current one.
        if ($this->isLocal() && $this->cache === null) {
            return true;
        }

        $fetched = $this->fetchedAt();

        return $fetched === null || $fetched->lt(now()->subHours($this->maxAgeHours));
    }

    /**
     * Fetch the registry and keep a copy on disk.
     *
     * @throws PackageException when it cannot be fetched or read.
     */
    public function refresh(): void
    {
        if ($problem = $this->problem()) {
            throw new PackageException($problem);
        }

        $data = json_decode($this->fetch(), true);

        if (! is_array($data) || ! is_array($data['packages'] ?? null)) {
            throw new PackageException(__('admin.store.errors.bad_registry', ['url' => $this->url]));
        }

        if ((int) ($data['schema'] ?? 1) > self::SCHEMA) {
            throw new PackageException(__('admin.store.errors.newer_schema'));
        }

        $this->error = null;
        $this->cache = ['fetched_at' => now()->getTimestamp(), 'url' => $this->url, 'data' => $data];
        $this->packages = null;

        File::ensureDirectoryExists(dirname($this->cachePath));
        File::put($this->cachePath, json_encode($this->cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Turn an address in the registry into an absolute one: web addresses
     * as they are, other addresses relative to the registry.
     */
    public function resolve(string $address): ?string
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

    /**
     * Download a release's zip to a temporary file and check its SHA-256 and
     * signature. The caller deletes the file.
     */
    public function download(PackageType $type, string $slug, RegistryRelease $release): string
    {
        $max = (int) config('zeems.store.max_download_kb', 51200) * 1024;
        $path = tempnam(sys_get_temp_dir(), 'zeems-store-');

        try {
            if (preg_match('~^https?://~i', $release->download)) {
                try {
                    $response = Http::timeout(120)->withOptions(['sink' => $path])->get($release->download);
                } catch (ConnectionException $e) {
                    throw new PackageException(__('admin.store.errors.download_failed', ['error' => $e->getMessage()]));
                }

                if (! $response->successful()) {
                    throw new PackageException(__('admin.store.errors.download_failed', ['error' => 'HTTP '.$response->status()]));
                }

                // A faked response in tests is not written to the sink.
                if (filesize($path) === 0 && $response->body() !== '') {
                    file_put_contents($path, $response->body());
                }
            } elseif ($this->isLocal() && is_file($release->download)) {
                copy($release->download, $path);
            } else {
                throw new PackageException(__('admin.store.errors.download_failed', ['error' => $release->download]));
            }

            clearstatcache(true, $path);
            if (filesize($path) > $max) {
                throw new PackageException(__('admin.store.errors.too_large'));
            }

            if (! hash_equals($release->sha256, hash_file('sha256', $path))) {
                throw new PackageException(__('admin.store.errors.checksum'));
            }

            if (! Signature::verify(Signature::message($type, $slug, $release->version, $release->sha256), $release->signature, $this->publicKeys)) {
                throw new PackageException(__('admin.store.errors.signature'));
            }

            return $path;
        } catch (Throwable $e) {
            @unlink($path);

            throw $e instanceof PackageException ? $e : new PackageException(__('admin.store.errors.download_failed', ['error' => $e->getMessage()]), previous: $e);
        }
    }

    public function isLocal(): bool
    {
        return $this->url !== '' && ! preg_match('~^[a-z][a-z0-9+.-]*://~i', $this->url);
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
                throw new PackageException(__('admin.store.errors.fetch_failed', ['url' => $this->url, 'error' => 'file not found']));
            }

            return $contents;
        }

        try {
            $response = Http::timeout(20)->acceptJson()->get($this->url);
        } catch (ConnectionException $e) {
            throw new PackageException(__('admin.store.errors.fetch_failed', ['url' => $this->url, 'error' => $e->getMessage()]));
        }

        if (! $response->successful()) {
            throw new PackageException(__('admin.store.errors.fetch_failed', ['url' => $this->url, 'error' => 'HTTP '.$response->status()]));
        }

        return $response->body();
    }

    /** @return array{fetched_at: int, url: string, data: array<string, mixed>}|null */
    private function cached(): ?array
    {
        if ($this->cache === null) {
            $data = is_file($this->cachePath) ? json_decode((string) file_get_contents($this->cachePath), true) : null;

            // A copy of another registry does not count.
            $this->cache = is_array($data) && ($data['url'] ?? null) === $this->url && is_array($data['data'] ?? null) && is_int($data['fetched_at'] ?? null)
                ? $data : false;
        }

        return $this->cache ?: null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, RegistryPackage>
     */
    private function parse(array $data): array
    {
        $packages = [];

        foreach ((array) ($data['packages'] ?? []) as $item) {
            if (is_array($item) && ($package = RegistryPackage::fromArray($item, fn ($address) => $this->resolve($address)))) {
                $packages[$package->key()] = $package;
            }
        }

        uasort($packages, fn ($a, $b) => strcasecmp($a->name(), $b->name()));

        return $packages;
    }
}
