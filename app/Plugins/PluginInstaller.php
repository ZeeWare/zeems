<?php

namespace App\Plugins;

use App\Packages\PackageManifest;
use App\Packages\PackageType;
use App\Packages\ZipInstaller;

/**
 * Installs a plugin from a zip file (see ZipInstaller). A plugin may not
 * replace an enabled one with an older version.
 */
class PluginInstaller extends ZipInstaller
{
    public function __construct(private readonly PluginManager $plugins) {}

    protected function type(): PackageType
    {
        return PackageType::Plugin;
    }

    protected function directory(): string
    {
        return $this->plugins->directory();
    }

    protected function slugPattern(): string
    {
        return PluginManifest::SLUG_PATTERN;
    }

    protected function manifest(string $slug, string $path, array $data): PackageManifest
    {
        return PluginManifest::fromArray($slug, $path, $data);
    }

    protected function installed(string $slug): ?PackageManifest
    {
        return $this->plugins->find($slug);
    }

    protected function guardReplace(PackageManifest $new, PackageManifest $old): void
    {
        if ($this->plugins->isEnabled($old->slug()) && version_compare($new->version(), $old->version(), '<')) {
            throw new PluginException(__('admin.plugins.errors.downgrade', ['name' => $old->name(), 'installed' => $old->version(), 'version' => $new->version()]));
        }
    }

    protected function refresh(): void
    {
        $this->plugins->refresh();
    }
}
