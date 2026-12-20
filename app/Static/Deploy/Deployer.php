<?php

namespace App\Static\Deploy;

use App\Languages\Languages;
use App\Models\Setting;
use App\Static\StaticSite;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use League\Flysystem\Filesystem;
use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Ftp\FtpConnectionOptions;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\PhpseclibV3\SftpConnectionProvider;
use phpseclib3\Net\SSH2;
use Throwable;

/**
 * Where the static site is sent after a build, and sending it.
 *
 * Settings: deploy.target (ftp, sftp, s3, netlify, cloudflare, git or empty), deploy.settings
 * (the fields of each target type, secrets encrypted), deploy.auto (send after
 * each build) and deploy.last (the result of the last send).
 */
class Deployer
{
    public const TYPES = ['ftp', 'sftp', 's3', 'netlify', 'cloudflare', 'git'];

    /** Files 0644 and folders 0755: the web server must be able to read them. */
    private const PUBLIC = ['visibility' => 'public', 'directory_visibility' => 'public'];

    /**
     * The form fields of each target type. Secrets are stored encrypted and
     * never sent back to the browser.
     *
     * @return array<string, array{input: string, secret?: bool, required?: bool, default?: mixed}>
     */
    public static function fields(string $type): array
    {
        return match ($type) {
            'ftp' => [
                'host' => ['input' => 'text', 'required' => true],
                'port' => ['input' => 'number', 'default' => 21],
                'username' => ['input' => 'text', 'required' => true],
                'password' => ['input' => 'password', 'secret' => true, 'required' => true],
                'root' => ['input' => 'text', 'default' => '/'],
                'ssl' => ['input' => 'checkbox', 'default' => true],
                'passive' => ['input' => 'checkbox', 'default' => true],
            ],
            'sftp' => [
                'host' => ['input' => 'text', 'required' => true],
                'port' => ['input' => 'number', 'default' => 22],
                'username' => ['input' => 'text', 'required' => true],
                'password' => ['input' => 'password', 'secret' => true],
                'private_key' => ['input' => 'textarea', 'secret' => true],
                'passphrase' => ['input' => 'password', 'secret' => true],
                'root' => ['input' => 'text', 'default' => '/'],
                'fingerprint' => ['input' => 'text'],
            ],
            's3' => [
                'bucket' => ['input' => 'text', 'required' => true],
                'region' => ['input' => 'text', 'required' => true, 'default' => 'eu-north-1'],
                'endpoint' => ['input' => 'url'],
                'prefix' => ['input' => 'text'],
                'access_key' => ['input' => 'text', 'required' => true],
                'secret_key' => ['input' => 'password', 'secret' => true, 'required' => true],
            ],
            'netlify' => [
                'site_id' => ['input' => 'text', 'required' => true],
                'token' => ['input' => 'password', 'secret' => true, 'required' => true],
            ],
            'cloudflare' => [
                'account_id' => ['input' => 'text', 'required' => true],
                'project' => ['input' => 'text', 'required' => true],
                'token' => ['input' => 'password', 'secret' => true, 'required' => true],
                'branch' => ['input' => 'text'],
            ],
            'git' => [
                'url' => ['input' => 'text', 'required' => true],
                'branch' => ['input' => 'text', 'required' => true, 'default' => 'main'],
                'folder' => ['input' => 'text'],
                'username' => ['input' => 'text'],
                'token' => ['input' => 'password', 'secret' => true],
                'author' => ['input' => 'text'],
            ],
            default => [],
        };
    }

    public function type(): ?string
    {
        $type = Setting::get('deploy.target');

        return in_array($type, self::TYPES, true) ? $type : null;
    }

    public function automatic(): bool
    {
        return (bool) Setting::get('deploy.auto', false) && $this->type() !== null;
    }

    /**
     * The settings of a target type, secrets decrypted, defaults filled in.
     *
     * @return array<string, mixed>
     */
    public function config(string $type): array
    {
        $stored = (array) (Setting::get('deploy.settings', [])[$type] ?? []);
        $config = [];

        foreach (self::fields($type) as $name => $field) {
            $value = $stored[$name] ?? $field['default'] ?? ($field['input'] === 'checkbox' ? false : '');

            if (($field['secret'] ?? false) && $value !== '') {
                try {
                    $value = Crypt::decryptString($value);
                } catch (DecryptException) {
                    $value = ''; // APP_KEY changed: the secret has to be entered again.
                }
            }

            $config[$name] = $value;
        }

        return $config;
    }

    /** Which secrets of a target type are stored, for "leave blank to keep" in the form. */
    public function storedSecrets(string $type): array
    {
        return array_keys(array_filter($this->config($type), fn ($value, $name) => (self::fields($type)[$name]['secret'] ?? false) && $value !== '', ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Save the target. Empty secret fields keep the stored value unless
     * listed in $forget.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $forget
     */
    public function save(?string $type, array $input, bool $auto, array $forget = []): void
    {
        $all = (array) Setting::get('deploy.settings', []);

        // A token pasted into a Git address is kept encrypted, like the token field.
        if ($type === 'git' && is_string($input['url'] ?? null)) {
            [$input['url'], $username, $token] = GitTarget::splitCredentials(trim($input['url']));
            if ($token !== '' && blank($input['token'] ?? null)) {
                $input['token'] = $token;
                $input['username'] = ($input['username'] ?? '') ?: $username;
            }
        }

        if ($type !== null) {
            $previous = (array) ($all[$type] ?? []);
            $values = [];

            foreach (self::fields($type) as $name => $field) {
                $value = $input[$name] ?? null;

                $values[$name] = match (true) {
                    $field['input'] === 'checkbox' => (bool) $value,
                    $field['input'] === 'number' => (int) ($value ?: $field['default']),
                    $field['secret'] ?? false => filled($value)
                        ? Crypt::encryptString(str_replace("\r\n", "\n", (string) $value))
                        : (in_array($name, $forget, true) ? '' : ($previous[$name] ?? '')),
                    default => trim((string) $value),
                };
            }

            // A new host means a new host key to trust.
            if ($type === 'sftp' && (($previous['host'] ?? null) !== $values['host'] || ($previous['port'] ?? null) !== $values['port']) && ($input['fingerprint'] ?? '') === ($previous['fingerprint'] ?? '')) {
                $values['fingerprint'] = '';
            }

            $all[$type] = $values;
        }

        Setting::put([
            'deploy.target' => $type,
            'deploy.settings' => $all,
            'deploy.auto' => $auto,
        ]);
    }

    /** A short, password-free description of the target, such as "ftp://user@example.com/public_html". */
    public function describe(?string $type = null): string
    {
        $type ??= $this->type();
        if ($type === null) {
            return '';
        }

        $c = $this->config($type);

        return match ($type) {
            'ftp', 'sftp' => sprintf('%s://%s@%s%s/%s', ($type === 'ftp' && $c['ssl']) ? 'ftps' : $type, $c['username'], $c['host'],
                $c['port'] && $c['port'] !== ($type === 'ftp' ? 21 : 22) ? ':'.$c['port'] : '', ltrim($c['root'], '/')),
            's3' => rtrim('s3://'.$c['bucket'].'/'.trim($c['prefix'], '/'), '/').($c['endpoint'] ? ' ('.parse_url($c['endpoint'], PHP_URL_HOST).')' : ''),
            'netlify' => 'Netlify: '.$c['site_id'],
            'cloudflare' => 'Cloudflare Pages: '.$c['project'].($c['branch'] ? ' · '.$c['branch'] : ''),
            'git' => GitTarget::safeUrl($c['url']).' · '.$c['branch'].($c['folder'] ? '/'.trim($c['folder'], '/') : ''),
        };
    }

    /**
     * The setting a language's own site changes in the target, by type:
     * another folder on the same server, another bucket, another Netlify site.
     */
    public const DOMAIN_SETTING = ['ftp' => 'root', 'sftp' => 'root', 's3' => 'bucket', 'netlify' => 'site_id', 'cloudflare' => 'project', 'git' => 'url'];

    /** @param  array<string, mixed>  $override  Settings that differ from the stored ones, for a language's own site. */
    public function make(?string $type = null, array $override = []): Target
    {
        $type ??= $this->type() ?? throw new DeployException(__('admin.deploy.errors.no_target'));
        $c = $override + $this->config($type);

        foreach (self::fields($type) as $name => $field) {
            if (($field['required'] ?? false) && blank($c[$name])) {
                throw new DeployException(__('admin.deploy.errors.incomplete', ['field' => __('admin.deploy.fields.'.$name)]));
            }
        }

        return match ($type) {
            'ftp' => $this->ftp($c),
            'sftp' => $this->sftp($c),
            's3' => new S3Target($c['bucket'], $c['region'], $c['access_key'], $c['secret_key'], $c['endpoint'], $c['prefix']),
            'netlify' => new NetlifyTarget($c['site_id'], $c['token']),
            'cloudflare' => new CloudflareTarget($c['account_id'], $c['project'], $c['token'], $c['branch']),
            'git' => $this->git($c),
        };
    }

    /** Connect and try writing. Returns a description of what was reached. */
    public function check(): string
    {
        if ($this->type() === 'sftp') {
            $this->trustHostKey();
        }

        return $this->make()->check();
    }

    /**
     * Send the built site to the target. One send at a time; a second one
     * waits for the first to finish.
     */
    public function deploy(bool $everything = false, ?callable $progress = null): DeployResult
    {
        $type = $this->type() ?? throw new DeployException(__('admin.deploy.errors.no_target'));
        $lock = Cache::lock('zeems:deploy', 1800);

        try {
            $lock->block(600);
        } catch (Throwable) {
            throw new DeployException(__('admin.deploy.errors.busy'));
        }

        $started = microtime(true);

        try {
            if ($type === 'sftp') {
                $this->trustHostKey();
            }

            $files = new LocalFiles(StaticSite::outputPath());
            $result = $this->make($type)->deploy($files, $everything, $progress)->withSeconds(microtime(true) - $started);
            $domains = $this->deployDomains($type, $everything, $progress);
            $this->record($type, $result, null, $domains);

            return $result;
        } catch (Throwable $e) {
            $this->record($type, null, $e);

            throw $e instanceof DeployException ? $e : new DeployException($e->getMessage(), previous: $e);
        } finally {
            $lock->release();
        }
    }

    /**
     * The sites of languages with their own domain, each to its own folder,
     * bucket or Netlify site. One that fails does not stop the others.
     *
     * @return array<string, array{ok: bool, uploaded?: int, error?: string}>
     */
    private function deployDomains(string $type, bool $everything, ?callable $progress): array
    {
        $results = [];

        foreach (Languages::published() as $language) {
            if ($language->domain === null) {
                continue;
            }

            $host = (string) $language->host();

            if ($language->deployTarget === null) {
                $results[$host] = ['ok' => false, 'error' => __('admin.deploy.errors.no_domain_target', ['language' => $language->name])];

                continue;
            }

            if (! is_dir(StaticSite::outputPath($host))) {
                $results[$host] = ['ok' => false, 'error' => __('admin.deploy.errors.not_built')];

                continue;
            }

            try {
                $result = $this->make($type, [self::DOMAIN_SETTING[$type] => $language->deployTarget])
                    ->deploy(new LocalFiles(StaticSite::outputPath($host)), $everything, $progress);
                $results[$host] = ['ok' => true, 'uploaded' => $result->uploaded];
            } catch (Throwable $e) {
                $results[$host] = ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        return $results;
    }

    /** After a build: send the site if automatic sending is on. Never throws. */
    public function deployIfAutomatic(): ?DeployResult
    {
        if (! $this->automatic()) {
            return null;
        }

        try {
            return $this->deploy();
        } catch (Throwable $e) {
            Log::error('Sending the static site failed: '.$e->getMessage(), ['exception' => $e]);

            return null;
        }
    }

    /**
     * @return array{finished_at: string, target: string, ok: bool, uploaded?: int, deleted?: int, unchanged?: int, bytes?: int, seconds?: float, error?: string}|null
     */
    public function last(): ?array
    {
        $last = Setting::get('deploy.last');

        return is_array($last) ? $last : null;
    }

    /** @param  array<string, array<string, mixed>>  $domains */
    private function record(string $type, ?DeployResult $result, ?Throwable $error = null, array $domains = []): void
    {
        Setting::put(['deploy.last' => ($domains !== [] ? ['domains' => $domains] : []) + [
            'finished_at' => now()->toIso8601String(),
            'target' => $this->describe($type),
            'ok' => $error === null,
            ...($result ? [
                'uploaded' => $result->uploaded,
                'deleted' => $result->deleted,
                'unchanged' => $result->unchanged,
                'bytes' => $result->bytes,
                'seconds' => round($result->seconds, 2),
                ...($result->url ? ['url' => $result->url] : []),
            ] : ['error' => $error?->getMessage()]),
        ]]);
    }

    /** @param  array<string, mixed>  $c */
    private function git(array $c): GitTarget
    {
        [$url, $username, $token] = GitTarget::splitCredentials(trim($c['url']));
        $c['username'] = $c['username'] ?: $username;
        $c['token'] = $c['token'] ?: $token;

        $folder = trim(str_replace('\\', '/', $c['folder']), '/');

        if (! preg_match('~^(https?|ssh|git|file)://\S+$|^[\w.-]+@[\w.-]+:\S+$~i', $url)) {
            throw new DeployException(__('admin.deploy.errors.git_url'));
        }
        if (! preg_match('~^[A-Za-z0-9._/-]+$~', $c['branch']) || str_contains($c['branch'], '..') || str_contains($folder, '..') || str_starts_with($folder, '.git')) {
            throw new DeployException(__('admin.deploy.errors.git_branch'));
        }

        // A clone of its own for each repository and branch, kept between sends.
        $workspace = dirname(StaticSite::outputPath()).'/zeems-git/'.substr(sha1($url.'#'.$c['branch']), 0, 16);

        return new GitTarget($url, $c['branch'], $c['username'], $c['token'], $folder,
            $c['author'] ?: Setting::get('site.name', config('app.name')).' <zeems@localhost>', $workspace);
    }

    /** @param  array<string, mixed>  $c */
    private function ftp(array $c): FilesystemTarget
    {
        if (! extension_loaded('ftp')) {
            throw new DeployException(__('admin.deploy.errors.no_ftp'));
        }

        return new FilesystemTarget(fn () => new Filesystem(new FtpAdapter(FtpConnectionOptions::fromArray([
            'host' => $c['host'],
            'port' => (int) $c['port'],
            'username' => $c['username'],
            'password' => $c['password'],
            'root' => $c['root'] ?: '/',
            'ssl' => (bool) $c['ssl'],
            'passive' => (bool) $c['passive'],
            'ignorePassiveAddress' => true,
            'timeout' => 30,
        ])), self::PUBLIC), $this->describe('ftp'));
    }

    /** @param  array<string, mixed>  $c */
    private function sftp(array $c): FilesystemTarget
    {
        if (blank($c['password']) && blank($c['private_key'])) {
            throw new DeployException(__('admin.deploy.errors.incomplete', ['field' => __('admin.deploy.fields.password')]));
        }

        return new FilesystemTarget(fn () => new Filesystem(new SftpAdapter(new SftpConnectionProvider(
            host: $c['host'],
            username: $c['username'],
            password: $c['password'] ?: null,
            privateKey: $c['private_key'] ?: null,
            passphrase: $c['passphrase'] ?: null,
            port: (int) $c['port'],
            timeout: 30,
            maxTries: 1,
            hostFingerprint: $c['fingerprint'] ?: null,
        ), $c['root'] ?: '/'), self::PUBLIC), $this->describe('sftp'));
    }

    /**
     * Trust on first use: the first successful connection test stores the
     * server's host key fingerprint, and later connections must match it.
     */
    private function trustHostKey(): void
    {
        $c = $this->config('sftp');

        if (filled($c['fingerprint']) || blank($c['host'])) {
            return;
        }

        try {
            $ssh = new SSH2($c['host'], (int) $c['port'], 15);
            $key = $ssh->getServerPublicHostKey();
            $ssh->disconnect();
        } catch (Throwable $e) {
            throw new DeployException(__('admin.deploy.errors.connect', ['target' => $c['host'], 'message' => $e->getMessage()]));
        }

        if (! is_string($key) || ! str_contains($key, ' ')) {
            throw new DeployException(__('admin.deploy.errors.connect', ['target' => $c['host'], 'message' => 'no host key']));
        }

        $fingerprint = self::fingerprint($key);
        $all = (array) Setting::get('deploy.settings', []);
        $all['sftp']['fingerprint'] = $fingerprint;
        Setting::put(['deploy.settings' => $all]);
    }

    /** OpenSSH-style SHA256 fingerprint of a public key line ("ssh-ed25519 AAAA..."). */
    public static function fingerprint(string $publicKey): string
    {
        return 'SHA256:'.rtrim(base64_encode(hash('sha256', base64_decode(explode(' ', $publicKey, 3)[1]), true)), '=');
    }
}
