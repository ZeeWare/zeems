<?php

namespace App\Static;

use App\Models\ContentType;
use App\Models\Setting;
use App\Plugins\PluginManager;
use App\Theme\ThemeManager;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Everything besides content that shapes every page: the settings, the
 * theme's templates, the enabled plugins, the content types and ZeeMS's own
 * templates and texts. A build stores it; when it differs at the next build,
 * the whole site is rendered again, whatever the change log says.
 *
 * That makes incremental builds safe from changes that do not go through
 * the change log, such as a template edited on the server or a plugin
 * updated by hand.
 */
final class Fingerprint
{
    /** Settings that never change what a page looks like. */
    private const IGNORED = ['static.', 'deploy.', 'updates.', 'ai.', 'ga4.credentials', 'ga4.property_id', 'gsc.'];

    public static function current(): string
    {
        $themes = app(ThemeManager::class);
        $plugins = app(PluginManager::class);
        $theme = $themes->activeSetting();

        $settings = Setting::query()->pluck('value', 'key')->all();
        $settings = array_filter($settings, fn ($key) => ! array_filter(self::IGNORED, fn ($prefix) => str_starts_with((string) $key, $prefix)), ARRAY_FILTER_USE_KEY);
        ksort($settings);

        $parts = [
            'zeems' => config('zeems.version'),
            'settings' => $settings,
            'theme' => $theme,
            'templates' => array_map(fn (string $dir) => self::folder($dir), array_unique([
                $themes->path($theme, 'templates'), $themes->path($theme, 'lang'), $themes->path($theme, 'theme.json'),
                $themes->path(ThemeManager::DEFAULT, 'templates'), $themes->path(ThemeManager::DEFAULT, 'lang'),
                resource_path('views'), lang_path(),
            ])),
            'plugins' => array_map(fn (string $slug) => [$slug, $plugins->find($slug)?->version(), self::folder($plugins->directory($slug), ['vendor', 'assets', 'node_modules'])], $plugins->enabled()),
            'content_types' => self::contentTypes(),
        ];

        return hash('sha256', (string) json_encode($parts));
    }

    /** A hash of every file in a folder (or of one file), by path and contents. */
    private static function folder(string $path, array $skip = []): string
    {
        if (is_file($path)) {
            return (string) md5_file($path);
        }

        if (! is_dir($path)) {
            return '';
        }

        $hashes = [];

        foreach (File::allFiles($path) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());

            if ($skip !== [] && in_array(explode('/', $relative)[0], $skip, true)) {
                continue;
            }

            $hashes[$relative] = md5_file($file->getPathname());
        }

        ksort($hashes);

        return md5((string) json_encode($hashes));
    }

    private static function contentTypes(): array
    {
        try {
            return ContentType::query()->orderBy('id')->get(['id', 'updated_at'])
                ->map(fn ($type) => $type->id.'@'.$type->updated_at?->toIso8601String())->all();
        } catch (Throwable) {
            return [];
        }
    }
}
