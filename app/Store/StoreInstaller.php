<?php

namespace App\Store;

use App\Packages\PackageException;
use App\Packages\PackageManifest;
use App\Packages\PackageType;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use App\Static\StaticSite;
use App\Theme\ThemeInstaller;
use App\Theme\ThemeManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Installs and updates plugins and themes from the registry.
 *
 * An update keeps a copy of the installed version. If installing the new
 * version, running its migrations or loading it (see HealthCheck) fails,
 * the copy is put back, so the site keeps running the version it had.
 * Migrations that already ran are not undone.
 */
class StoreInstaller
{
    public function __construct(
        private readonly Registry $registry,
        private readonly PluginManager $plugins,
        private readonly PluginInstaller $pluginInstaller,
        private readonly ThemeManager $themes,
        private readonly ThemeInstaller $themeInstaller,
        private readonly HealthCheck $health,
    ) {}

    /** Install a package that is not installed yet, at its newest version that runs here. */
    public function install(PackageType $type, string $slug): PackageManifest
    {
        if ($this->installed($type, $slug)) {
            throw new PackageException(__('admin.store.errors.already_installed'));
        }

        [, $release] = $this->release($type, $slug);
        $zip = $this->registry->download($type, $slug, $release);

        try {
            return $this->installer($type)->install($zip, $slug)['manifest'];
        } finally {
            @unlink($zip);
        }
    }

    /**
     * Update an installed package to its newest version that runs here.
     *
     * @return array{manifest: PackageManifest, from: string}
     */
    public function update(PackageType $type, string $slug): array
    {
        $current = $this->installed($type, $slug) ?? throw new PackageException(__('admin.store.errors.not_installed', ['slug' => $slug]));
        [, $release] = $this->release($type, $slug);

        if (version_compare($release->version, $current->version(), '<=')) {
            throw new PackageException(__('admin.store.errors.up_to_date', ['name' => $current->name(), 'version' => $current->version()]));
        }

        $zip = $this->registry->download($type, $slug, $release);
        $directory = dirname($current->path());
        $backup = $directory.'/.backup-'.$slug.'-'.Str::random(6);

        try {
            if (! File::copyDirectory($current->path(), $backup)) {
                throw new PackageException(__('admin.packages.errors.not_writable', ['path' => $directory]));
            }

            try {
                $manifest = $this->installer($type)->install($zip, $slug)['manifest'];

                // New migrations and activate() of an enabled plugin.
                if ($type === PackageType::Plugin && $this->plugins->isEnabled($slug)) {
                    $this->plugins->enable($slug);
                }

                if ($error = $this->health->check($type, $slug)) {
                    throw new PackageException(__('admin.store.errors.health', ['error' => $error]));
                }
            } catch (Throwable $e) {
                $this->restore($type, $current->path(), $backup);
                Log::warning("Updating {$type->value} {$slug} to {$release->version} failed and was rolled back: ".$e->getMessage());

                throw new PackageException(__('admin.store.errors.rolled_back', [
                    'name' => $current->name(), 'version' => $release->version, 'previous' => $current->version(), 'error' => $e->getMessage(),
                ]), previous: $e);
            }
        } finally {
            @unlink($zip);
            File::deleteDirectory($backup);
        }

        if ($type === PackageType::Theme && $slug === $this->themes->activeSetting()) {
            StaticSite::contentChanged();
        }

        return ['manifest' => $manifest, 'from' => $current->version()];
    }

    public function installed(PackageType $type, string $slug): ?PackageManifest
    {
        return $type === PackageType::Plugin ? $this->plugins->find($slug) : $this->themes->find($slug);
    }

    /** @return array{RegistryPackage, RegistryRelease} */
    private function release(PackageType $type, string $slug): array
    {
        $package = $this->registry->find($type, $slug) ?? throw new PackageException(__('admin.store.errors.not_in_registry', ['slug' => $slug]));
        $release = $package->latestCompatible() ?? throw new PackageException($package->latest()->incompatibility() ?? __('admin.store.errors.incompatible'));

        return [$package, $release];
    }

    private function installer(PackageType $type): PluginInstaller|ThemeInstaller
    {
        return $type === PackageType::Plugin ? $this->pluginInstaller : $this->themeInstaller;
    }

    private function restore(PackageType $type, string $path, string $backup): void
    {
        File::deleteDirectory($path);
        File::moveDirectory($backup, $path);

        $type === PackageType::Plugin ? $this->plugins->refresh() : $this->themes->refresh();
    }
}
