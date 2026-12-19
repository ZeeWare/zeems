<?php

namespace App\Packages;

use App\Plugins\Version;

/**
 * The "requires" part of plugin.json, theme.json and the store's registry:
 *
 *   {"zeems": ">=0.1", "php": ">=8.3", "extensions": ["curl"]}
 */
final class Requirements
{
    /**
     * Why something with these requirements cannot run on this server, or null when it can.
     *
     * @param  array<string, mixed>  $requires
     */
    public static function check(array $requires): ?string
    {
        if (isset($requires['zeems']) && ! Version::satisfies((string) config('zeems.version'), (string) $requires['zeems'])) {
            return __('admin.packages.errors.requires_zeems', ['constraint' => $requires['zeems'], 'version' => config('zeems.version')]);
        }

        if (isset($requires['php']) && ! Version::satisfies(PHP_VERSION, (string) $requires['php'])) {
            return __('admin.packages.errors.requires_php', ['constraint' => $requires['php'], 'version' => PHP_VERSION]);
        }

        foreach ((array) ($requires['extensions'] ?? []) as $extension) {
            if (! extension_loaded((string) $extension)) {
                return __('admin.packages.errors.requires_extension', ['extension' => $extension]);
            }
        }

        return null;
    }

    /** @param  string|array<string, string>|null  $text A text, or one per language. */
    public static function localized(string|array|null $text): string
    {
        if ($text === null || is_string($text)) {
            return (string) $text;
        }

        return (string) ($text[app()->getLocale()] ?? $text['en'] ?? reset($text) ?: '');
    }
}
