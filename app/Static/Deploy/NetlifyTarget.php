<?php

namespace App\Static\Deploy;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Netlify's file digest deploys: ZeeMS sends a list of checksums, Netlify
 * answers with the files it does not have yet, and only those are sent.
 * Netlify reads the _redirects file, so redirects become real 301s.
 */
class NetlifyTarget implements Target
{
    public const API = 'https://api.netlify.com/api/v1/';

    public function __construct(
        private readonly string $siteId,
        private readonly string $token,
    ) {}

    public function deploy(LocalFiles $files, bool $everything = false, ?callable $progress = null): DeployResult
    {
        $digests = [];
        foreach ($files->files as $path => $file) {
            $digests['/'.$path] = $file['sha1'];
        }

        $deploy = $this->call(fn ($http) => $http->post('sites/'.rawurlencode($this->siteId).'/deploys', ['files' => $digests]))->json();
        $required = array_flip($deploy['required'] ?? []);
        $uploaded = $bytes = 0;

        foreach ($files->files as $path => $file) {
            if (! isset($required[$file['sha1']])) {
                continue;
            }

            unset($required[$file['sha1']]); // Same content, one upload.
            $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));

            $this->call(fn ($http) => $http->timeout(120)
                ->withBody((string) file_get_contents($file['path']), 'application/octet-stream')
                ->put('deploys/'.rawurlencode((string) $deploy['id']).'/files/'.$encoded), $path);

            $uploaded++;
            $bytes += $file['size'];
            $progress && $progress($path);
        }

        // Netlify replaces the whole site with this deploy, so removed pages go away by themselves.
        return new DeployResult($uploaded, 0, count($files->files) - $uploaded, $bytes);
    }

    public function check(): string
    {
        $site = $this->call(fn ($http) => $http->get('sites/'.rawurlencode($this->siteId)))->json();

        return trim(($site['name'] ?? $this->siteId).' '.($site['ssl_url'] ?? $site['url'] ?? ''));
    }

    /** @param  callable(PendingRequest): Response  $request */
    private function call(callable $request, ?string $path = null): Response
    {
        try {
            $response = $request(Http::baseUrl(self::API)->withToken($this->token)->acceptJson()->timeout(30));
        } catch (ConnectionException $e) {
            throw new DeployException(__('admin.deploy.errors.connect', ['target' => 'Netlify', 'message' => $e->getMessage()]));
        }

        if ($response->successful()) {
            return $response;
        }

        throw new DeployException(match ($response->status()) {
            401, 403 => __('admin.deploy.errors.netlify_token'),
            404 => __('admin.deploy.errors.netlify_site', ['site' => $this->siteId]),
            default => __('admin.deploy.errors.file', [
                'path' => $path ?? 'Netlify',
                'message' => $response->json('message') ?? 'HTTP '.$response->status(),
            ]),
        });
    }
}
