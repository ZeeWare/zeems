<?php

namespace App\Plugins;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Installs a plugin from a zip file. The zip holds plugin.json either at its
 * root or in one top folder. The plugin is unpacked next to the plugins
 * folder and moved into place only when it is complete and valid.
 *
 * Refused: paths that leave the folder, symlinks, more than MAX_FILES files,
 * more than MAX_BYTES unpacked, and a plugin that would replace an enabled
 * one with an older version.
 */
class PluginInstaller
{
    public const MAX_FILES = 5000;

    public const MAX_BYTES = 100 * 1024 * 1024;

    public function __construct(private readonly PluginManager $plugins) {}

    /**
     * @return array{manifest: PluginManifest, updated: ?string} The installed plugin, and the version it replaced.
     */
    public function install(string $zipPath): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new PluginException(__('admin.plugins.errors.no_zip'));
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new PluginException(__('admin.plugins.errors.bad_zip'));
        }

        $staging = $this->plugins->directory('.installing-'.Str::random(8));

        try {
            $root = $this->checkEntries($zip);
            File::ensureDirectoryExists($staging);

            $extracted = $zip->extractTo($staging.'/unpacked');
            $zip->close();
            $zip = null;

            if (! $extracted) {
                throw new PluginException(__('admin.plugins.errors.bad_zip'));
            }

            $source = rtrim($staging.'/unpacked/'.$root, '/');
            $slug = $this->slug($source, $root);
            $target = $this->plugins->directory($slug);

            // Validate under its final name.
            $unpacked = $staging.'/'.$slug.'.new';
            File::moveDirectory($source, $unpacked);
            $manifest = PluginManifest::fromArray($slug, $unpacked, $this->readJson($unpacked));
            File::moveDirectory($unpacked, $staging.'/'.$slug);

            $updated = null;
            if (is_dir($target)) {
                $existing = $this->plugins->find($slug);
                $updated = $existing?->version() ?? '?';

                if ($existing && $this->plugins->isEnabled($slug) && version_compare($manifest->version(), $existing->version(), '<')) {
                    throw new PluginException(__('admin.plugins.errors.downgrade', ['name' => $existing->name(), 'installed' => $existing->version(), 'version' => $manifest->version()]));
                }

                File::deleteDirectory($target);
            }

            if (! File::moveDirectory($staging.'/'.$slug, $target)) {
                throw new PluginException(__('admin.plugins.errors.not_writable', ['path' => $this->plugins->directory()]));
            }

            $this->plugins->refresh();

            return ['manifest' => $this->plugins->find($slug) ?? $manifest, 'updated' => $updated];
        } catch (PluginException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new PluginException(__('admin.plugins.errors.install_failed', ['error' => $e->getMessage()]), previous: $e);
        } finally {
            $zip?->close();
            File::deleteDirectory($staging);
        }
    }

    /** Check every entry, and return the folder inside the zip that holds plugin.json ('' for the root). */
    private function checkEntries(ZipArchive $zip): string
    {
        if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_FILES) {
            throw new PluginException(__('admin.plugins.errors.bad_zip'));
        }

        $bytes = 0;
        $manifests = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) $stat['name']);

            if ($name === '' || str_starts_with($name, '/') || preg_match('~(^|/)\.\.(/|$)~', $name) || preg_match('~^[A-Za-z]:~', $name) || str_contains($name, "\0")) {
                throw new PluginException(__('admin.plugins.errors.unsafe_zip', ['file' => $name]));
            }

            // Unix file type in the upper bits of the external attributes: refuse symlinks.
            if ($zip->getExternalAttributesIndex($i, $os, $attributes) && $os === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                throw new PluginException(__('admin.plugins.errors.unsafe_zip', ['file' => $name]));
            }

            $bytes += (int) $stat['size'];
            if ($bytes > self::MAX_BYTES) {
                throw new PluginException(__('admin.plugins.errors.too_large'));
            }

            if (basename($name) === 'plugin.json' && substr_count(trim($name, '/'), '/') <= 1) {
                $manifests[] = trim(dirname($name), './');
            }
        }

        // Skip folders that macOS adds to zips.
        $manifests = array_values(array_filter($manifests, fn ($dir) => ! str_starts_with($dir, '__MACOSX')));

        if (count($manifests) !== 1) {
            throw new PluginException(__('admin.plugins.errors.no_manifest_in_zip'));
        }

        return $manifests[0];
    }

    /** The slug: "slug" in plugin.json, else the zip's top folder, else the name. */
    private function slug(string $source, string $root): string
    {
        $data = $this->readJson($source);
        $candidates = [$data['slug'] ?? null, $root !== '' ? preg_replace('/-(v?\d+(\.\d+)*)$/', '', basename($root)) : null, Str::slug((string) (is_array($data['name'] ?? null) ? reset($data['name']) : ($data['name'] ?? '')))];

        foreach ($candidates as $slug) {
            if (is_string($slug) && preg_match(PluginManifest::SLUG_PATTERN, $slug) && strlen($slug) <= 64) {
                return $slug;
            }
        }

        throw new PluginException(__('admin.plugins.errors.bad_slug', ['slug' => (string) ($data['slug'] ?? basename($root))]));
    }

    /** @return array<string, mixed> */
    private function readJson(string $dir): array
    {
        $data = json_decode((string) @file_get_contents($dir.'/plugin.json'), true);

        if (! is_array($data)) {
            throw new PluginException(__('admin.plugins.errors.bad_json', ['slug' => basename($dir), 'error' => json_last_error_msg()]));
        }

        return $data;
    }
}
