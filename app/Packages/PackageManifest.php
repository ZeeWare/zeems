<?php

namespace App\Packages;

/**
 * What plugins and themes have in common: the parts of plugin.json and
 * theme.json that installing, the store and updates need.
 */
interface PackageManifest
{
    public function type(): PackageType;

    public function slug(): string;

    public function name(): string;

    public function version(): string;

    public function description(): string;

    public function author(): string;

    public function homepage(): ?string;

    public function license(): string;

    public function path(string $file = ''): string;

    /** Why the package cannot run on this server, or null when it can. */
    public function incompatibility(): ?string;
}
