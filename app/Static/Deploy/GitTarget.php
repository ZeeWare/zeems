<?php

namespace App\Static\Deploy;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

/**
 * A branch in a Git repository: GitHub Pages, GitLab Pages, Codeberg Pages,
 * or any host that publishes or builds from Git (Cloudflare Pages, Netlify
 * and Vercel connected to a repository, or a server that pulls).
 *
 * ZeeMS keeps a clone of the branch, copies the build into it, and commits
 * and pushes only when something changed. Like the FTP and S3 targets it
 * removes only files it put there itself, listed in .zeems-manifest.json:
 * a README, a LICENSE or GitHub Pages' CNAME file stay. A .nojekyll file is
 * added so GitHub Pages serves every file as it is.
 *
 * Needs the git program on the server. An HTTPS token is sent as a header
 * through git's environment: it is never on a command line, in a URL or in
 * the clone's settings.
 */
class GitTarget implements Target
{
    public const MANIFEST = '.zeems-manifest.json';

    /** Never removed, even when ZeeMS did not put them there. */
    private const KEEP = ['.nojekyll', 'CNAME', self::MANIFEST];

    public function __construct(
        private readonly string $url,
        private readonly string $branch,
        private readonly string $username,
        private readonly string $token,
        private readonly string $folder,
        private readonly string $author,
        private readonly string $workspace,
    ) {
        if ((new ExecutableFinder)->find('git') === null) {
            throw new DeployException(__('admin.deploy.errors.no_git'));
        }
    }

    public function deploy(LocalFiles $files, bool $everything = false, ?callable $progress = null): DeployResult
    {
        if ($everything) {
            File::deleteDirectory($this->workspace);
        }

        $this->checkout();

        $root = rtrim($this->workspace.'/'.$this->folder, '/');
        File::ensureDirectoryExists($root);
        $before = $this->manifest($root);
        $uploaded = $unchanged = $deleted = $bytes = 0;

        foreach ($files->files as $path => $file) {
            $target = $root.'/'.$path;

            if (is_file($target) && md5_file($target) === $file['md5']) {
                $unchanged++;

                continue;
            }

            File::ensureDirectoryExists(dirname($target));
            File::copy($file['path'], $target);
            $uploaded++;
            $bytes += $file['size'];
            $progress && $progress($path);
        }

        foreach (array_diff($before, array_keys($files->files), self::KEEP) as $path) {
            if (! str_contains($path, '..') && is_file($root.'/'.$path)) {
                File::delete($root.'/'.$path);
                $deleted++;
            }
        }

        if (! is_file($root.'/.nojekyll')) {
            File::put($root.'/.nojekyll', '');
        }
        File::put($root.'/'.self::MANIFEST, json_encode(['generator' => 'ZeeMS', 'files' => array_keys($files->files)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        $this->git(['add', '--all', '--', $this->folder !== '' ? $this->folder : '.']);

        if (trim($this->git(['status', '--porcelain'])) !== '') {
            [$name, $email] = $this->authorParts();
            $this->git(['commit', '--quiet', '--no-verify', '-m', sprintf('Publish the site: %d changed, %d removed', $uploaded, $deleted)], [
                'GIT_AUTHOR_NAME' => $name, 'GIT_AUTHOR_EMAIL' => $email,
                'GIT_COMMITTER_NAME' => $name, 'GIT_COMMITTER_EMAIL' => $email,
            ]);
            $this->git(['push', '--quiet', 'origin', 'HEAD:refs/heads/'.$this->branch], timeout: 1800);
        }

        return new DeployResult($uploaded, $deleted, $unchanged, $bytes);
    }

    public function check(): string
    {
        $heads = $this->git(['ls-remote', '--heads', $this->url, 'refs/heads/'.$this->branch], dir: null);

        return self::safeUrl($this->url).' · '.$this->branch.(trim($heads) === '' ? ' ('.__('admin.deploy.git_new_branch').')' : '');
    }

    /** The clone, at the remote branch as it is now; a new, empty branch when there is none yet. */
    private function checkout(): void
    {
        if (! is_dir($this->workspace.'/.git')) {
            File::deleteDirectory($this->workspace);
            File::ensureDirectoryExists($this->workspace);
            $this->git(['init', '--quiet']);
            $this->git(['remote', 'add', 'origin', $this->url]);
        } else {
            $this->git(['remote', 'set-url', 'origin', $this->url]);
        }

        $exists = trim($this->git(['ls-remote', '--heads', 'origin', 'refs/heads/'.$this->branch])) !== '';

        if ($exists) {
            $this->git(['fetch', '--quiet', '--depth', '1', 'origin', 'refs/heads/'.$this->branch], timeout: 1800);
            $this->git(['checkout', '--quiet', '--force', '-B', $this->branch, 'FETCH_HEAD']);
            $this->git(['clean', '--quiet', '-d', '--force', '-x']);
        } else {
            $this->git(['checkout', '--quiet', '--orphan', $this->branch]);
            $this->git(['rm', '-r', '--quiet', '--cached', '--ignore-unmatch', '.']);
            $this->git(['clean', '--quiet', '-d', '--force', '-x']);
        }
    }

    /** @return list<string> The files ZeeMS put in the folder last time. */
    private function manifest(string $root): array
    {
        $data = is_file($root.'/'.self::MANIFEST) ? json_decode((string) file_get_contents($root.'/'.self::MANIFEST), true) : null;

        return array_values(array_filter((array) ($data['files'] ?? []), 'is_string'));
    }

    /**
     * Run git. Its output comes back; a failure becomes a message for the
     * site owner.
     *
     * @param  list<string>  $arguments
     * @param  array<string, string>  $env
     */
    private function git(array $arguments, array $env = [], ?string $dir = '', int $timeout = 120): string
    {
        $result = Process::path($dir === '' ? $this->workspace : ($dir ?? sys_get_temp_dir()))
            ->env($env + $this->environment())
            ->timeout($timeout)
            ->run(['git', ...$arguments]);

        if ($result->successful()) {
            return $result->output();
        }

        $error = trim(str_replace($this->token !== '' ? $this->token : "\0", '***', $result->errorOutput() ?: $result->output()));

        throw new DeployException(match (true) {
            (bool) preg_match('/Authentication failed|could not read Username|terminal prompts disabled|403|401|Permission denied|denied to/i', $error) => __('admin.deploy.errors.git_auth'),
            (bool) preg_match('/not found|does not appear to be a git repository|Repository not found/i', $error) => __('admin.deploy.errors.git_repo', ['url' => self::safeUrl($this->url)]),
            default => __('admin.deploy.errors.git', ['message' => $error]),
        });
    }

    /** @return array<string, string> */
    private function environment(): array
    {
        $env = [
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_SSH_COMMAND' => 'ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new',
            // Leave the server's own git settings and hooks out of it.
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_CONFIG_GLOBAL' => '/dev/null',
        ];

        if ($this->token !== '' && preg_match('~^https?://~i', $this->url)) {
            $env += [
                'GIT_CONFIG_COUNT' => '1',
                'GIT_CONFIG_KEY_0' => 'http.extraHeader',
                'GIT_CONFIG_VALUE_0' => 'Authorization: Basic '.base64_encode(($this->username ?: 'x-access-token').':'.$this->token),
            ];
        }

        return $env;
    }

    /** @return array{0: string, 1: string} */
    private function authorParts(): array
    {
        if (preg_match('/^\s*(.+?)\s*<([^<>\s]+@[^<>\s]+)>\s*$/', $this->author, $m)) {
            return [$m[1], $m[2]];
        }

        return [$this->author !== '' ? $this->author : 'ZeeMS', 'zeems@localhost'];
    }

    /**
     * "https://user:token@host/repo.git" → ["https://host/repo.git", "user", "token"].
     * A lone "https://token@host/…" is a token.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function splitCredentials(string $url): array
    {
        if (! preg_match('~^(https?://)([^:@/]+)(?::([^@/]*))?@(.+)$~i', $url, $m)) {
            return [$url, '', ''];
        }

        $user = rawurldecode($m[2]);
        $secret = rawurldecode($m[3] ?? '');

        return $secret === '' ? [$m[1].$m[4], '', $user] : [$m[1].$m[4], $user, $secret];
    }

    /** The address without a password or token in it, to show. */
    public static function safeUrl(string $url): string
    {
        return (string) preg_replace('~^([a-z][a-z0-9+.-]*://)[^@/]*@~i', '$1', $url);
    }
}
