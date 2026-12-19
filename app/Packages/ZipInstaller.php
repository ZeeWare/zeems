<?php

namespace App\Packages;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Installs a plugin or theme from a zip file. The zip holds the manifest
 * (plugin.json or theme.json) either at its root or in one top folder. The
 * package is unpacked next to the others and moved into place only when it
 * is complete and valid.
 *
 * Refused: paths that leave the folder, symlinks, more than MAX_FILES files
 * and more than MAX_BYTES unpacked.
 */
abstract class ZipInstaller
{
    public const MAX_FILES = 5000;

    public const MAX_BYTES = 100 * 1024 * 1024;

    abstract protected function type(): PackageType;

    /** The folder packages of this type live in. */
    abstract protected function directory(): string;

    /**
     * Read and check the manifest of an unpacked package.
     *
     * @param  array<string, mixed>  $data
     */
    abstract protected function manifest(string $slug, string $path, array $data): PackageManifest;

    /** The installed package with this slug, if there is one. */
    abstract protected function installed(string $slug): ?PackageManifest;

    /** Throw when $new may not replace $old, e.g. an older version of an enabled plugin. */
    protected function guardReplace(PackageManifest $new, PackageManifest $old): void {}

    /** Forget what was found on disk, after a package was added or replaced. */
    abstract protected function refresh(): void;

    /** @return string A slug pattern for the folder name. */
    abstract protected function slugPattern(): string;

    /**
     * @param  string|null  $slug  The slug the package must have, for installs from the store.
     * @return array{manifest: PackageManifest, updated: ?string} The installed package, and the version it replaced.
     */
    public function install(string $zipPath, ?string $slug = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new PackageException(__('admin.packages.errors.no_zip'));
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new PackageException(__('admin.packages.errors.bad_zip'));
        }

        $directory = rtrim($this->directory(), '/');
        $staging = $directory.'/.installing-'.Str::random(8);

        try {
            File::ensureDirectoryExists($directory);
            $root = $this->checkEntries($zip);
            File::ensureDirectoryExists($staging);

            $extracted = $zip->extractTo($staging.'/zip');
            $zip->close();
            $zip = null;

            if (! $extracted) {
                throw new PackageException(__('admin.packages.errors.bad_zip'));
            }

            $source = rtrim($staging.'/zip/'.$root, '/');
            $found = $this->slug($source, $root);

            if ($slug !== null && $found !== $slug) {
                throw new PackageException(__('admin.packages.errors.wrong_slug', ['expected' => $slug, 'slug' => $found]));
            }

            $target = $directory.'/'.$found;

            // Validate under its final name.
            $unpacked = $staging.'/package/'.$found;
            File::ensureDirectoryExists(dirname($unpacked));
            File::moveDirectory($source, $unpacked);
            $manifest = $this->manifest($found, $unpacked, $this->readJson($unpacked));

            $updated = null;
            if (is_dir($target)) {
                $existing = $this->installed($found);
                $updated = $existing?->version() ?? '?';

                if ($existing) {
                    $this->guardReplace($manifest, $existing);
                }

                File::deleteDirectory($target);
            }

            if (! File::moveDirectory($unpacked, $target)) {
                throw new PackageException(__('admin.packages.errors.not_writable', ['path' => $directory]));
            }

            $this->refresh();

            return ['manifest' => $this->installed($found) ?? $manifest, 'updated' => $updated];
        } catch (PackageException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new PackageException(__('admin.packages.errors.install_failed', ['error' => $e->getMessage()]), previous: $e);
        } finally {
            $zip?->close();
            File::deleteDirectory($staging);
        }
    }

    /** Check every entry, and return the folder inside the zip that holds the manifest ('' for the root). */
    private function checkEntries(ZipArchive $zip): string
    {
        if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_FILES) {
            throw new PackageException(__('admin.packages.errors.bad_zip'));
        }

        $bytes = 0;
        $manifests = [];
        $file = $this->type()->manifestFile();

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) $stat['name']);

            if ($name === '' || str_starts_with($name, '/') || preg_match('~(^|/)\.\.(/|$)~', $name) || preg_match('~^[A-Za-z]:~', $name) || str_contains($name, "\0")) {
                throw new PackageException(__('admin.packages.errors.unsafe_zip', ['file' => $name]));
            }

            // Unix file type in the upper bits of the external attributes: refuse symlinks.
            if ($zip->getExternalAttributesIndex($i, $os, $attributes) && $os === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                throw new PackageException(__('admin.packages.errors.unsafe_zip', ['file' => $name]));
            }

            $bytes += (int) $stat['size'];
            if ($bytes > self::MAX_BYTES) {
                throw new PackageException(__('admin.packages.errors.too_large'));
            }

            if (basename($name) === $file && substr_count(trim($name, '/'), '/') <= 1) {
                $manifests[] = trim(dirname($name), './');
            }
        }

        // Skip folders that macOS adds to zips.
        $manifests = array_values(array_filter($manifests, fn ($dir) => ! str_starts_with($dir, '__MACOSX')));

        if (count($manifests) !== 1) {
            throw new PackageException(__('admin.packages.errors.no_manifest_in_zip', ['file' => $file]));
        }

        return $manifests[0];
    }

    /** The slug: "slug" in the manifest, else the zip's top folder, else the name. */
    private function slug(string $source, string $root): string
    {
        $data = $this->readJson($source);
        $candidates = [
            $data['slug'] ?? null,
            $root !== '' ? preg_replace('/-(v?\d+(\.\d+)*)$/', '', basename($root)) : null,
            Str::slug(Requirements::localized(is_string($data['name'] ?? null) || is_array($data['name'] ?? null) ? $data['name'] : '')),
        ];

        foreach ($candidates as $slug) {
            if (is_string($slug) && preg_match($this->slugPattern(), $slug) && strlen($slug) <= 64) {
                return $slug;
            }
        }

        throw new PackageException(__('admin.packages.errors.bad_slug', ['slug' => (string) ($data['slug'] ?? basename($root))]));
    }

    /** @return array<string, mixed> */
    private function readJson(string $dir): array
    {
        $file = $this->type()->manifestFile();
        $data = json_decode((string) @file_get_contents($dir.'/'.$file), true);

        if (! is_array($data)) {
            throw new PackageException(__('admin.packages.errors.bad_json', ['file' => $file, 'slug' => basename($dir), 'error' => json_last_error_msg()]));
        }

        return $data;
    }
}
