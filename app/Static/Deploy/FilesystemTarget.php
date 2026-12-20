<?php

namespace App\Static\Deploy;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToReadFile;
use Throwable;

/**
 * FTP, FTPS and SFTP, through Flysystem. A manifest on the server records
 * what ZeeMS sent last time, so only changed files are sent, and only files
 * ZeeMS put there are ever deleted.
 */
class FilesystemTarget implements Target
{
    public const MANIFEST = '.zeems-manifest.json';

    /**
     * @param  callable(): Filesystem  $connect
     */
    public function __construct(
        private readonly mixed $connect,
        private readonly string $description,
    ) {}

    public function deploy(LocalFiles $files, bool $everything = false, ?callable $progress = null): DeployResult
    {
        $disk = $this->filesystem();
        $before = $everything ? [] : $this->manifest($disk);
        $after = [];
        $uploaded = $unchanged = $bytes = $deleted = 0;

        foreach ($files->files as $path => $file) {
            $after[$path] = $file['sha1'];

            if (($before[$path] ?? null) === $file['sha1']) {
                $unchanged++;

                continue;
            }

            $this->attempt(function () use ($disk, $path, $file) {
                $stream = fopen($file['path'], 'rb');

                try {
                    $disk->writeStream($path, $stream);
                } finally {
                    is_resource($stream) && fclose($stream);
                }
            }, $path);

            $uploaded++;
            $bytes += $file['size'];
            $progress && $progress($path);
        }

        foreach (array_diff_key($before, $after) as $path => $hash) {
            $this->attempt(fn () => $disk->delete($path), $path);
            $deleted++;
        }

        $this->attempt(fn () => $disk->write(self::MANIFEST, json_encode(['generator' => 'ZeeMS', 'files' => $after], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)), self::MANIFEST);

        return new DeployResult($uploaded, $deleted, $unchanged, $bytes);
    }

    public function check(): string
    {
        $disk = $this->filesystem();
        $this->manifest($disk);

        // Write and remove a small file: proves the folder is writable.
        $this->attempt(function () use ($disk) {
            $disk->write('.zeems-check', 'ZeeMS');
            $disk->delete('.zeems-check');
        }, '.zeems-check');

        return $this->description;
    }

    private function filesystem(): Filesystem
    {
        try {
            return ($this->connect)();
        } catch (DeployException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new DeployException(self::missingRoot($e) ?? __('admin.deploy.errors.connect', ['target' => $this->description, 'message' => self::reason($e)]));
        }
    }

    /** Clearer messages for a folder that is not on the server, and for an SFTP host key that changed. */
    private static function missingRoot(Throwable $e): ?string
    {
        for (; $e; $e = $e->getPrevious()) {
            if (preg_match('/connection root.*?: (\S+)/', $e->getMessage(), $m)) {
                return __('admin.deploy.errors.no_root', ['folder' => $m[1]]);
            }

            if (str_contains($e->getMessage(), 'authenticity of host')) {
                return __('admin.deploy.errors.host_key');
            }
        }

        return null;
    }

    /** @return array<string, string> */
    private function manifest(Filesystem $disk): array
    {
        try {
            // The first request to the server, so connection problems show up here.
            if (! $disk->fileExists(self::MANIFEST)) {
                return [];
            }

            $data = json_decode($disk->read(self::MANIFEST), true);
        } catch (UnableToReadFile) {
            return [];
        } catch (Throwable $e) {
            throw new DeployException(self::missingRoot($e) ?? __('admin.deploy.errors.connect', ['target' => $this->description, 'message' => self::reason($e)]));
        }

        return is_array($data['files'] ?? null) ? $data['files'] : [];
    }

    private function attempt(callable $operation, string $path): void
    {
        try {
            $operation();
        } catch (FilesystemException $e) {
            throw new DeployException(__('admin.deploy.errors.file', ['path' => $path, 'message' => self::reason($e)]));
        }
    }

    /** The most useful message in a chain of exceptions. */
    private static function reason(Throwable $e): string
    {
        while ($e->getPrevious()) {
            $e = $e->getPrevious();
        }

        return trim($e->getMessage()) ?: $e::class;
    }
}
