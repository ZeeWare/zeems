<?php

namespace App\Static\Deploy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Amazon S3 and S3-compatible storage (Cloudflare R2, Backblaze B2,
 * DigitalOcean Spaces, MinIO). Requests are signed with AWS Signature
 * Version 4, so no AWS SDK is needed.
 */
class S3Target implements Target
{
    public const MANIFEST = '.zeems-manifest.json';

    public function __construct(
        private readonly string $bucket,
        private readonly string $region,
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly string $endpoint = '',
        private readonly string $prefix = '',
    ) {}

    public function deploy(LocalFiles $files, bool $everything = false, ?callable $progress = null): DeployResult
    {
        $before = $everything ? [] : $this->manifest();
        $after = [];
        $uploaded = $unchanged = $bytes = $deleted = 0;

        foreach ($files->files as $path => $file) {
            $after[$path] = $file['sha1'];

            if (($before[$path] ?? null) === $file['sha1']) {
                $unchanged++;

                continue;
            }

            $this->send('PUT', $path, (string) file_get_contents($file['path']), [
                'Content-Type' => LocalFiles::mimeType($path),
                'Cache-Control' => LocalFiles::cacheControl($path),
            ]);
            $uploaded++;
            $bytes += $file['size'];
            $progress && $progress($path);
        }

        foreach (array_keys(array_diff_key($before, $after)) as $path) {
            $this->send('DELETE', $path);
            $deleted++;
        }

        $this->send('PUT', self::MANIFEST, json_encode(['generator' => 'ZeeMS', 'files' => $after], JSON_UNESCAPED_SLASHES), [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ]);

        return new DeployResult($uploaded, $deleted, $unchanged, $bytes);
    }

    public function check(): string
    {
        $this->send('PUT', '.zeems-check', 'ZeeMS', ['Content-Type' => 'text/plain']);
        $this->send('DELETE', '.zeems-check');

        return 's3://'.$this->bucket.'/'.trim($this->prefix, '/');
    }

    /** @return array<string, string> */
    private function manifest(): array
    {
        // Without the ListBucket permission S3 answers 403 for a missing object, not 404.
        $response = $this->send('GET', self::MANIFEST, allowMissing: true);
        $data = $response->successful() ? json_decode($response->body(), true) : null;

        return is_array($data['files'] ?? null) ? $data['files'] : [];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function send(string $method, string $path, string $body = '', array $headers = [], bool $allowMissing = false): Response
    {
        [$url, $host, $uri] = $this->location($path);
        $now = now('UTC')->format('Ymd\THis\Z');
        $payloadHash = hash('sha256', $body);

        $signed = [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $now,
        ];

        try {
            $request = Http::timeout(60)->withHeaders($headers + [
                'x-amz-content-sha256' => $payloadHash,
                'x-amz-date' => $now,
                'Authorization' => $this->authorization($method, $uri, $signed, $payloadHash, $now),
            ]);

            $response = ($method === 'PUT' ? $request->withBody($body, $headers['Content-Type'] ?? 'application/octet-stream') : $request)
                ->send($method, $url);
        } catch (ConnectionException $e) {
            throw new DeployException(__('admin.deploy.errors.connect', ['target' => $host, 'message' => $e->getMessage()]));
        }

        if ($response->successful() || ($allowMissing && in_array($response->status(), [403, 404], true))) {
            return $response;
        }

        throw new DeployException($this->explain($response, $path));
    }

    /**
     * The URL for an object. AWS uses the bucket as a subdomain; custom
     * endpoints and buckets with dots in their names use a path instead.
     *
     * @return array{string, string, string} URL, host, and the path as it is signed
     */
    private function location(string $path): array
    {
        $key = ltrim(trim($this->prefix, '/').'/'.$path, '/');
        $encoded = implode('/', array_map('rawurlencode', explode('/', $key)));

        if ($this->endpoint !== '' || str_contains($this->bucket, '.')) {
            $base = rtrim($this->endpoint ?: 'https://s3.'.$this->region.'.amazonaws.com', '/');
            $host = (string) parse_url($base, PHP_URL_HOST).(parse_url($base, PHP_URL_PORT) ? ':'.parse_url($base, PHP_URL_PORT) : '');
            $uri = '/'.rawurlencode($this->bucket).'/'.$encoded;

            return [$base.$uri, $host, $uri];
        }

        $host = $this->bucket.'.s3.'.$this->region.'.amazonaws.com';

        return ['https://'.$host.'/'.$encoded, $host, '/'.$encoded];
    }

    /** @param  array<string, string>  $signed  Lower-case header names */
    private function authorization(string $method, string $uri, array $signed, string $payloadHash, string $now): string
    {
        ksort($signed);
        $date = substr($now, 0, 8);
        $scope = "$date/{$this->region}/s3/aws4_request";
        $names = implode(';', array_keys($signed));

        $canonical = implode("\n", [
            $method,
            $uri,
            '',
            implode('', array_map(fn ($name, $value) => $name.':'.trim($value)."\n", array_keys($signed), $signed)),
            $names,
            $payloadHash,
        ]);

        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $now, $scope, hash('sha256', $canonical)]);

        $key = 'AWS4'.$this->secretKey;
        foreach ([$date, $this->region, 's3', 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }

        return sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->accessKey, $scope, $names, hash_hmac('sha256', $toSign, $key),
        );
    }

    private function explain(Response $response, string $path): string
    {
        $code = preg_match('~<Code>([^<]+)</Code>~', $response->body(), $m) ? $m[1] : '';
        $message = preg_match('~<Message>([^<]+)</Message>~', $response->body(), $m) ? html_entity_decode($m[1]) : 'HTTP '.$response->status();

        return match ($code) {
            'NoSuchBucket' => __('admin.deploy.errors.s3_bucket', ['bucket' => $this->bucket]),
            'InvalidAccessKeyId', 'SignatureDoesNotMatch' => __('admin.deploy.errors.s3_keys'),
            'AccessDenied' => __('admin.deploy.errors.s3_denied', ['bucket' => $this->bucket]),
            'PermanentRedirect', 'AuthorizationHeaderMalformed', 'IllegalLocationConstraintException' => __('admin.deploy.errors.s3_region'),
            default => __('admin.deploy.errors.file', ['path' => $path, 'message' => trim($code.' '.$message)]),
        };
    }
}
