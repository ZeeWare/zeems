<?php

namespace App\Packages;

use App\Auth\Permission;

/**
 * What can be installed from a zip file or the store: plugins and themes.
 */
enum PackageType: string
{
    case Plugin = 'plugin';
    case Theme = 'theme';

    /** The manifest file at the root of the package: plugin.json or theme.json. */
    public function manifestFile(): string
    {
        return $this->value.'.json';
    }

    /** The permission needed to install, update and delete packages of this type. */
    public function permission(): string
    {
        return match ($this) {
            self::Plugin => Permission::PLUGINS_MANAGE,
            self::Theme => Permission::THEMES_MANAGE,
        };
    }

    public function label(): string
    {
        return __('admin.packages.types.'.$this->value);
    }
}
