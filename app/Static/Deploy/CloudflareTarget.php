<?php

namespace App\Static\Deploy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare Pages, by Direct Upload: the same steps as `wrangler pages
 * deploy`. Files are named by a hash of their contents; ZeeMS asks which
 * ones Cloudflare does not have yet, sends only those, and then creates a
 * deployment from a list of every path and its hash. Like Netlify, each
 * deployment is the whole site, so removed pages go away by themselves.
 *
 * _redirects becomes real 301s. A _headers file is added so media files are
 * cached for a year and theme files for a day.
 */
class CloudflareTarget implements Target
{
    public const API = 'https://api.cloudflare.com/client/v4/';

    /** Cloudflare Pages' limits per file and per deployment. */
    public const MAX_FILE = 25 * 1024 * 1024;

    public const MAX_FILES = 20000;

    /** Sent beside the files, not as files. */
    private const SPECIAL = ['_redirects', '_headers', '_routes.json', '_worker.js'];

    /** One upload request at most this big, or this many files. */
    private const BUCKET_BYTES = 40 * 1024 * 1024;

    private const BUCKET_FILES = 1000;

    private ?string $jwt = null;

    public function __construct(
        private readonly string $accountId,
        private readonly string $project,
        private readonly string $token,
        private readonly string $branch = '',
    ) {}

    public function deploy(LocalFiles $files, bool $everything = false, ?callable $progress = null): DeployResult
    {
        $manifest = $byHash = $special = [];

        foreach ($files->files as $path => $file) {
            if (in_array($path, self::SPECIAL, true)) {
                $special[$path] = (string) file_get_contents($file['path']);

                continue;
            }

            if ($file['size'] > self::MAX_FILE) {
                throw new DeployException(__('admin.deploy.errors.cloudflare_too_big', ['path' => $path, 'size' => '25 MB']));
            }

            $hash = self::hash($path, $file);
            $manifest['/'.$path] = $hash;
            $byHash[$hash] ??= $file + ['relative' => $path];
        }

        if (count($manifest) > self::MAX_FILES) {
            throw new DeployException(__('admin.deploy.errors.cloudflare_too_many', ['count' => count($manifest), 'max' => self::MAX_FILES]));
        }

        $hashes = array_keys($byHash);
        $missing = $everything || $hashes === [] ? $hashes
            : (array) $this->assets('pages/assets/check-missing', ['hashes' => $hashes])->json('result');
        $bytes = 0;

        foreach ($this->buckets(array_intersect_key($byHash, array_flip($missing))) as $bucket) {
            $this->assets('pages/assets/upload', array_map(fn (array $file, string $hash) => [
                'key' => $hash,
                'value' => base64_encode((string) file_get_contents($file['path'])),
                'metadata' => ['contentType' => LocalFiles::mimeType($file['relative'])],
                'base64' => true,
            ], $bucket, array_keys($bucket)));

            foreach ($bucket as $file) {
                $bytes += $file['size'];
                $progress && $progress($file['relative']);
            }
        }

        if ($hashes !== []) {
            $this->assets('pages/assets/upsert-hashes', ['hashes' => $hashes]);
        }

        $special['_headers'] ??= self::headers();

        $request = fn (PendingRequest $http) => array_reduce(array_keys($special), fn (PendingRequest $http, string $name) => $http->attach($name, $special[$name], $name), $http)
            ->post($this->projectPath('deployments'), array_filter([
                'manifest' => json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT),
                'branch' => $this->branch ?: null,
                'commit_message' => 'Published from ZeeMS',
                'commit_dirty' => 'true',
            ]));
        $deployment = $this->call($request)->json('result');

        return new DeployResult(count($missing), 0, count($manifest) - count($missing), $bytes, url: $deployment['url'] ?? null);
    }

    public function check(): string
    {
        $project = $this->call(fn (PendingRequest $http) => $http->get($this->projectPath()))->json('result');
        $this->uploadToken();

        $address = 'https://'.($project['subdomain'] ?? $this->project.'.pages.dev');
        $domains = array_diff((array) ($project['domains'] ?? []), [$project['subdomain'] ?? '']);

        return trim($address.($domains !== [] ? ' ('.implode(', ', $domains).')' : '').($this->branch ? ' · '.$this->branch : ''));
    }

    /**
     * The name Cloudflare Pages gives a file, as wrangler does: the first 32
     * hex characters of BLAKE3(base64(contents) + extension). Remembered by
     * the file's SHA-1, so unchanged files are not hashed again.
     *
     * @param  array{path: string, sha1: string}  $file
     */
    public static function hash(string $path, array $file): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return Cache::rememberForever('zeems:cf-hash:'.$file['sha1'].':'.$extension, fn () => substr(
            Blake3::hex(base64_encode((string) file_get_contents($file['path'])).$extension), 0, 32,
        ));
    }

    /** Cache rules for Cloudflare, as the other targets send them with each file. */
    public static function headers(): string
    {
        return "/media/*\n  Cache-Control: ".LocalFiles::cacheControl('media/x')."\n"
            ."/themes/*\n  Cache-Control: ".LocalFiles::cacheControl('themes/x')."\n";
    }

    /**
     * @param  array<string, array<string, mixed>>  $files  By hash.
     * @return list<array<string, array<string, mixed>>>
     */
    private function buckets(array $files): array
    {
        $buckets = [];
        $current = [];
        $size = 0;

        foreach ($files as $hash => $file) {
            // Base64 makes files a third bigger.
            $encoded = (int) ceil($file['size'] / 3) * 4;

            if ($current !== [] && ($size + $encoded > self::BUCKET_BYTES || count($current) >= self::BUCKET_FILES)) {
                $buckets[] = $current;
                $current = [];
                $size = 0;
            }

            $current[$hash] = $file;
            $size += $encoded;
        }

        return $current === [] ? $buckets : [...$buckets, $current];
    }

    private function projectPath(string $path = ''): string
    {
        return 'accounts/'.rawurlencode($this->accountId).'/pages/projects/'.rawurlencode($this->project).($path !== '' ? '/'.$path : '');
    }

    /** The short-lived key that the asset endpoints take instead of the API token. */
    private function uploadToken(bool $fresh = false): string
    {
        if ($this->jwt === null || $fresh) {
            $this->jwt = (string) $this->call(fn (PendingRequest $http) => $http->get($this->projectPath('upload-token')))->json('result.jwt');
        }

        return $this->jwt;
    }

    /** A call to the asset endpoints; an expired upload key is fetched again once. */
    private function assets(string $path, array $body): Response
    {
        $send = fn (string $jwt) => fn (PendingRequest $http) => $http->withToken($jwt)->timeout(300)->post($path, $body);

        try {
            return $this->call($send($this->uploadToken()));
        } catch (DeployException $e) {
            if ($e->getCode() !== 401) {
                throw $e;
            }

            return $this->call($send($this->uploadToken(fresh: true)));
        }
    }

    /** @param  callable(PendingRequest): Response  $request */
    private function call(callable $request): Response
    {
        try {
            $response = $request(Http::baseUrl(self::API)->withToken($this->token)->acceptJson()->timeout(60));
        } catch (ConnectionException $e) {
            throw new DeployException(__('admin.deploy.errors.connect', ['target' => 'Cloudflare', 'message' => $e->getMessage()]));
        }

        if ($response->successful() && $response->json('success') !== false) {
            return $response;
        }

        $message = collect((array) $response->json('errors'))->pluck('message')->filter()->implode(' ') ?: 'HTTP '.$response->status();

        throw new DeployException(match (true) {
            $response->status() === 401, $response->status() === 403 => __('admin.deploy.errors.cloudflare_token'),
            $response->status() === 404 => __('admin.deploy.errors.cloudflare_project', ['project' => $this->project]),
            default => __('admin.deploy.errors.file', ['path' => 'Cloudflare', 'message' => $message]),
        }, $response->status());
    }
}
