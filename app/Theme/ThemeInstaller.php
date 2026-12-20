<?php

namespace App\Theme;

use App\Packages\PackageManifest;
use App\Packages\PackageType;
use App\Packages\ZipInstaller;

/** Installs a theme from a zip file (see ZipInstaller). */
class ThemeInstaller extends ZipInstaller
{
    public function __construct(private readonly ThemeManager $themes) {}

    protected function type(): PackageType
    {
        return PackageType::Theme;
    }

    protected function directory(): string
    {
        return $this->themes->directory();
    }

    protected function slugPattern(): string
    {
        return ThemeManifest::SLUG_PATTERN;
    }

    protected function manifest(string $slug, string $path, array $data): PackageManifest
    {
        return ThemeManifest::fromArray($slug, $path, $data);
    }

    protected function installed(string $slug): ?PackageManifest
    {
        return $this->themes->find($slug);
    }

    protected function refresh(): void
    {
        $this->themes->refresh();
    }
}
