<?php

namespace App\Updates;

use App\Models\Setting;
use App\Packages\PackageException;
use App\Static\StaticSite;
use App\Store\RegistryRelease;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Updates ZeeMS itself from a signed release.
 *
 *  1. The zip is downloaded, its SHA-256 and signature checked, and it is
 *     unpacked next to ZeeMS (in .zeems-update/), and checked.
 *  2. The site goes into maintenance mode.
 *  3. Each part of ZeeMS (app/, vendor/, config/, …) is moved aside and the
 *     new one moved in. Renaming on one disk is instant, so the site is
 *     never left with half a folder.
 *  4. Migrations run, caches are cleared, and a check renders the home page
 *     with the new code, each in a new PHP process.
 *  5. If anything fails, the old parts are moved back.
 *
 * What belongs to the site is never touched: .env, storage/, plugins/,
 * themes/, public/media and anything else not in CORE.
 */
class Updater
{
    /** The parts of ZeeMS an update replaces, when the release has them. */
    public const CORE = [
        'app', 'bootstrap', 'config', 'lang', 'resources', 'routes', 'vendor', 'docs',
        'artisan', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'vite.config.js',
        'README.md', 'LICENSE',
    ];

    /**
     * Folders shared with the site: each entry the release has in them is
     * replaced, and everything else is kept, such as public/media and the
     * SQLite database the installer puts in database/.
     */
    public const MERGE = ['public', 'database'];

    /** Files a release must have. */
    public const REQUIRED = ['artisan', 'bootstrap/app.php', 'config/zeems.php', 'vendor/autoload.php', 'public/index.php'];

    /** In public/, these belong to the site even if a release has them. */
    public const PUBLIC_KEEP = ['media', 'storage', 'hot'];

    /** Never in a release, and never replaced: database files. */
    public const DATABASE_FILES = ['*.sqlite', '*.sqlite3', '*.db', '*.sqlite-journal', '*.sqlite-wal', '*.sqlite-shm'];

    public const MAX_FILES = 100000;

    public const MAX_BYTES = 1024 * 1024 * 1024;

    /** @var list<array{string, bool}> Parts moved so far: the path, and whether there was an old one. */
    private array $journal = [];

    private bool $swapping = false;

    private bool $tookDown = false;

    private ?string $work = null;

    private bool $guarded = false;

    public function __construct(
        private readonly CoreUpdates $updates,
        private readonly UpdateSteps $steps,
    ) {}

    public function root(): string
    {
        return rtrim((string) config('zeems.updates.root'), '/');
    }

    /**
     * Why ZeeMS cannot update itself on this site, or [] when it can.
     *
     * @return list<string>
     */
    public function obstacles(): array
    {
        $method = $this->updates->method();

        if ($method !== 'zip') {
            return [__('admin.updates.method.'.$method)];
        }

        if ($problem = $this->updates->feed()->problem()) {
            return [$problem];
        }

        if (! class_exists(ZipArchive::class)) {
            return [__('admin.packages.errors.no_zip')];
        }

        $root = $this->root();
        $obstacles = [];

        foreach ([$root, ...array_map(fn ($part) => $root.'/'.$part, [...self::MERGE, ...self::CORE])] as $path) {
            if (file_exists($path) && ! is_writable($path)) {
                $obstacles[] = __('admin.updates.errors.not_writable', ['path' => $path]);
            }
        }

        return $obstacles;
    }

    /**
     * Update to $release.
     *
     * @return array{from: string, to: string}
     *
     * @throws PackageException when the update cannot be done, or failed and was rolled back.
     */
    public function update(RegistryRelease $release): array
    {
        if ($obstacles = $this->obstacles()) {
            throw new PackageException(implode("\n", $obstacles));
        }

        $from = $this->updates->current();

        if (version_compare($release->version, $from, '<=')) {
            throw new PackageException(__('admin.updates.errors.not_newer', ['version' => $release->version, 'current' => $from]));
        }

        if ($reason = $release->incompatibility()) {
            throw new PackageException($reason);
        }

        $root = $this->root();
        File::ensureDirectoryExists($root.'/.zeems-update');
        $lock = fopen($root.'/.zeems-update/.lock', 'c');

        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new PackageException(__('admin.updates.errors.running'));
        }

        @set_time_limit(0);
        ignore_user_abort(true);
        $this->work = $root.'/.zeems-update/'.preg_replace('/[^0-9A-Za-z.-]/', '', $release->version).'-'.Str::random(6);
        $zip = null;

        try {
            if ($problem = $this->steps->prepare($root)) {
                throw new PackageException($problem);
            }

            $zip = $this->updates->feed()->download($release);
            $source = $this->unpack($zip, $this->work.'/new');
            $this->checkRelease($source, $release->version);

            $this->swap($source, $release->version);
        } finally {
            if ($zip) {
                @unlink($zip);
            }

            File::deleteDirectory($this->work);
            $this->work = null;
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        Log::info("ZeeMS was updated from {$from} to {$release->version}.");

        // Pages may render differently with the new version.
        if (StaticSite::enabled()) {
            Setting::put(['static.dirty' => true]);
        }

        return ['from' => $from, 'to' => $release->version];
    }

    /** Move the new parts in, run the steps, and move the old parts back if anything fails. */
    private function swap(string $source, string $version): void
    {
        $root = $this->root();
        $backup = $this->work.'/old';
        $parts = $this->parts($source);
        $recache = is_file($root.'/bootstrap/cache/config.php') || glob($root.'/bootstrap/cache/routes*.php');

        foreach (self::MERGE as $folder) {
            File::ensureDirectoryExists($backup.'/'.$folder);
            File::ensureDirectoryExists($this->work.'/failed/'.$folder);
            File::ensureDirectoryExists($root.'/'.$folder);
        }
        $this->guard();

        $this->tookDown = $this->steps->down();
        $this->journal = [];
        $this->swapping = true;

        try {
            foreach ($parts as $part) {
                $live = $root.'/'.$part;
                $exists = $this->exists($live);

                if ($exists && ! rename($live, $backup.'/'.$part)) {
                    throw new PackageException(__('admin.updates.errors.not_writable', ['path' => $live]));
                }

                $this->journal[] = [$part, $exists];

                if (! rename($source.'/'.$part, $live)) {
                    throw new PackageException(__('admin.updates.errors.not_writable', ['path' => $live]));
                }
            }

            if (! is_dir($root.'/bootstrap/cache')) {
                @mkdir($root.'/bootstrap/cache', 0775, true);
            }

            $this->resetCaches();

            if ($error = $this->steps->finish($root, $version, (bool) $recache)) {
                throw new PackageException($error);
            }
        } catch (Throwable $e) {
            $this->rollback();
            $this->steps->afterRollback($root, (bool) $recache);

            if ($this->tookDown) {
                $this->steps->up();
            }

            Log::warning("Updating ZeeMS to {$version} failed and was rolled back: ".$e->getMessage());

            throw new PackageException(__('admin.updates.errors.rolled_back', [
                'version' => $version, 'previous' => $this->updates->current(), 'error' => $e->getMessage(),
            ]), previous: $e);
        } finally {
            $this->swapping = false;
        }

        if ($this->tookDown) {
            $this->steps->up();
        }
    }

    /** Put the old parts back, newest move first. Plain PHP only: the new files may be broken. */
    private function rollback(): void
    {
        $root = $this->root();

        foreach (array_reverse($this->journal) as [$part, $existed]) {
            $live = $root.'/'.$part;

            if ($this->exists($live)) {
                @rename($live, $this->work.'/failed/'.$part);
            }

            if ($existed) {
                @rename($this->work.'/old/'.$part, $live);
            }
        }

        $this->journal = [];
        $this->resetCaches();
    }

    /** If PHP dies while the parts are being swapped (a fatal error, a time limit), put the old ones back. */
    private function guard(): void
    {
        if ($this->guarded) {
            return;
        }

        $this->guarded = true;

        register_shutdown_function(function () {
            if (! $this->swapping) {
                return;
            }

            $this->swapping = false;
            $this->rollback();

            if ($this->tookDown) {
                try {
                    $this->steps->up();
                } catch (Throwable) {
                    // The site stays in maintenance mode; `php artisan up` ends it.
                }
            }
        });
    }

    /**
     * The parts to replace: those in CORE the release has, and each entry in
     * its MERGE folders except the site's own.
     *
     * @return list<string>
     */
    private function parts(string $source): array
    {
        $parts = array_values(array_filter(self::CORE, fn ($part) => $this->exists($source.'/'.$part)));

        $media = rtrim((string) config('zeems.media.path'), '/');
        $keep = [
            'public' => [...self::PUBLIC_KEEP, ...(dirname($media) === $this->root().'/public' ? [basename($media)] : [])],
            'database' => [],
        ];

        foreach (self::MERGE as $folder) {
            foreach (is_dir($source.'/'.$folder) ? scandir($source.'/'.$folder) : [] as $entry) {
                $isDatabase = array_filter(self::DATABASE_FILES, fn ($pattern) => fnmatch($pattern, $entry)) !== [];

                if ($entry !== '.' && $entry !== '..' && ! $isDatabase && ! in_array($entry, $keep[$folder], true)) {
                    $parts[] = $folder.'/'.$entry;
                }
            }
        }

        // Never replace a folder the site keeps its own files in.
        $root = realpath($this->root()) ?: $this->root();
        foreach ($this->siteData() as $path) {
            foreach ($parts as $part) {
                if ($path === $root.'/'.$part || str_starts_with($path, $root.'/'.$part.'/')) {
                    throw new PackageException(__('admin.updates.errors.site_data', ['path' => $path, 'part' => $part]));
                }
            }
        }

        return $parts;
    }

    /**
     * Where the site keeps its own files: databases, media, plugins, themes,
     * the static site and settings.
     *
     * @return list<string>
     */
    private function siteData(): array
    {
        $paths = [
            config('zeems.media.path'), config('zeems.static.path'), config('zeems.plugins.path'), config('zeems.themes.path'),
            config('zeems.lock_path'), config('zeems.env_path'), storage_path(),
        ];

        foreach ((array) config('database.connections') as $connection) {
            if (($connection['driver'] ?? null) === 'sqlite' && is_string($connection['database'] ?? null) && $connection['database'] !== ':memory:') {
                $paths[] = $connection['database'];
            }
        }

        return array_values(array_filter(array_map(function ($path) {
            if (! is_string($path) || $path === '') {
                return null;
            }

            $real = realpath($path);

            return rtrim($real !== false ? $real : $path, '/');
        }, $paths)));
    }

    /** Unpack the release, and return the folder that holds ZeeMS: the zip's root, or its one top folder. */
    private function unpack(string $zipPath, string $target): string
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new PackageException(__('admin.packages.errors.bad_zip'));
        }

        try {
            if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_FILES) {
                throw new PackageException(__('admin.packages.errors.bad_zip'));
            }

            $bytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string) $stat['name']);

                if ($name === '' || str_starts_with($name, '/') || preg_match('~(^|/)\.\.(/|$)~', $name) || preg_match('~^[A-Za-z]:~', $name) || str_contains($name, "\0")) {
                    throw new PackageException(__('admin.packages.errors.unsafe_zip', ['file' => $name]));
                }

                if ($zip->getExternalAttributesIndex($i, $os, $attributes) && $os === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                    throw new PackageException(__('admin.packages.errors.unsafe_zip', ['file' => $name]));
                }

                $bytes += (int) $stat['size'];
                if ($bytes > self::MAX_BYTES) {
                    throw new PackageException(__('admin.packages.errors.too_large'));
                }
            }

            File::ensureDirectoryExists($target);
            if (! $zip->extractTo($target)) {
                throw new PackageException(__('admin.packages.errors.bad_zip'));
            }
        } finally {
            $zip->close();
        }

        if (is_file($target.'/artisan')) {
            return $target;
        }

        $folders = array_values(array_filter(glob($target.'/*', GLOB_ONLYDIR) ?: [], fn ($dir) => basename($dir) !== '__MACOSX'));

        if (count($folders) === 1 && is_file($folders[0].'/artisan')) {
            return $folders[0];
        }

        throw new PackageException(__('admin.updates.errors.not_zeems'));
    }

    private function checkRelease(string $source, string $version): void
    {
        foreach (self::REQUIRED as $file) {
            if (! is_file($source.'/'.$file)) {
                throw new PackageException(__('admin.updates.errors.missing', ['file' => $file]));
            }
        }

        $found = self::versionIn($source) ?? '?';

        if ($found !== $version) {
            throw new PackageException(__('admin.updates.errors.wrong_version', ['version' => $version, 'found' => $found]));
        }
    }

    /** The version a ZeeMS folder says it is, read from its config/zeems.php without running it. */
    public static function versionIn(string $root): ?string
    {
        $config = @file_get_contents($root.'/config/zeems.php');

        return is_string($config) && preg_match("/'version'\\s*=>\\s*'([^']+)'/", $config, $m) ? $m[1] : null;
    }

    private function exists(string $path): bool
    {
        return file_exists($path) || is_link($path);
    }

    private function resetCaches(): void
    {
        clearstatcache(true);

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }
}
