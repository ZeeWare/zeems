<?php

namespace App\Store;

use App\Packages\PackageManifest;
use App\Packages\PackageType;
use App\Plugins\PluginManager;
use App\Theme\ThemeManager;

/**
 * Installed plugins and themes with a newer version in the registry that
 * runs on this server.
 */
class Updates
{
    public function __construct(
        private readonly Registry $registry,
        private readonly PluginManager $plugins,
        private readonly ThemeManager $themes,
    ) {}

    /**
     * @param  bool  $online  Fetch the registry if the copy on disk is old.
     * @return array<string, array{type: PackageType, slug: string, installed: PackageManifest, package: RegistryPackage, release: RegistryRelease, changes: list<RegistryRelease>}>
     */
    public function available(bool $online = true): array
    {
        $packages = $online ? $this->registry->packages() : $this->registry->cachedPackages();
        $updates = [];

        foreach ($this->installedPackages() as $installed) {
            $package = $packages[$installed->type()->value.':'.$installed->slug()] ?? null;
            $release = $package?->latestCompatible();

            if ($release && version_compare($release->version, $installed->version(), '>')) {
                $updates[$package->key()] = [
                    'type' => $installed->type(),
                    'slug' => $installed->slug(),
                    'installed' => $installed,
                    'package' => $package,
                    'release' => $release,
                    'changes' => $package->newerThan($installed->version(), $release->version),
                ];
            }
        }

        return $updates;
    }

    /** The number of updates, from the copy of the registry on disk. */
    public function count(): int
    {
        try {
            return count($this->available(false));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return list<PackageManifest> */
    private function installedPackages(): array
    {
        return [
            ...array_values(array_filter($this->plugins->all(), fn ($p) => $p instanceof PackageManifest)),
            ...array_values($this->themes->valid()),
        ];
    }
}
