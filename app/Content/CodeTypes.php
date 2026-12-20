<?php

namespace App\Content;

use App\Models\ContentType;
use App\Packages\Requirements;
use App\Plugins\PluginManager;
use App\Theme\ThemeManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Content types that enabled plugins and the active theme bring along, in
 * content-types/*.json:
 *
 *   {
 *     "handle": "event",
 *     "name": {"en": "Event", "sv": "Evenemang"},
 *     "name_plural": {"en": "Events", "sv": "Evenemang"},
 *     "prefix": "events",
 *     "fields": [{"key": "start", "type": "datetime", "label": "Starts", "required": true, "schema": "startDate"}],
 *     "settings": {"schema_type": "Event", "sort_by": "start", "sort_direction": "asc"}
 *   }
 *
 * They are copied into the database, so entries can belong to them, and kept
 * up to date with the files. Their fields and settings come from the files;
 * administrators can change the address, or make the type their own.
 */
final class CodeTypes
{
    /**
     * Create and update the types from the files.
     *
     * @return list<string> Problems, for the admin: invalid files and handles taken by other types.
     */
    public static function sync(): array
    {
        $problems = [];

        foreach (self::definitions() as $source => $files) {
            foreach ($files as $file) {
                try {
                    self::syncFile($source, $file);
                } catch (ValidationException $e) {
                    $problems[] = __('admin.content.errors.code_invalid', ['file' => self::relative($file), 'errors' => implode(' ', array_merge(...array_values($e->errors())))]);
                } catch (CodeTypeConflict $e) {
                    $problems[] = $e->getMessage();
                } catch (Throwable $e) {
                    Log::warning('Content type '.$file.' could not be read: '.$e->getMessage());
                    $problems[] = __('admin.content.errors.code_invalid', ['file' => self::relative($file), 'errors' => $e->getMessage()]);
                }
            }
        }

        ContentType::flushCache();

        return $problems;
    }

    /** @return array<string, list<string>> JSON files by source ("plugin:<slug>", "theme:<slug>"). */
    public static function definitions(): array
    {
        $sources = [];
        $plugins = app(PluginManager::class);

        foreach ($plugins->enabled() as $slug) {
            if ($manifest = $plugins->find($slug)) {
                $sources['plugin:'.$slug] = glob($manifest->path('content-types/*.json')) ?: [];
            }
        }

        $themes = app(ThemeManager::class);
        $theme = $themes->activeSetting();
        $sources['theme:'.$theme] = glob($themes->path($theme, 'content-types/*.json')) ?: [];

        return array_filter($sources);
    }

    /** "Plugin Events" or "Theme Calm", for the admin. */
    public static function describe(?string $source): ?string
    {
        if ($source === null) {
            return null;
        }

        [$kind, $slug] = explode(':', $source, 2) + [1 => ''];
        $name = $kind === 'plugin'
            ? app(PluginManager::class)->find($slug)?->name()
            : app(ThemeManager::class)->find($slug)?->name();

        return __('admin.content.source_'.$kind, ['name' => $name ?? $slug]);
    }

    private static function syncFile(string $source, string $file): void
    {
        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data)) {
            throw new \RuntimeException(json_last_error_msg());
        }

        $input = [
            'handle' => (string) ($data['handle'] ?? pathinfo($file, PATHINFO_FILENAME)),
            'name' => Requirements::localized($data['name'] ?? null),
            'name_plural' => Requirements::localized($data['name_plural'] ?? $data['name'] ?? null),
            'prefix' => (string) ($data['prefix'] ?? ''),
            'fields' => array_map(fn ($field) => is_array($field) ? [
                ...$field,
                'label' => Requirements::localized($field['label'] ?? $field['key'] ?? ''),
                'hint' => Requirements::localized($field['hint'] ?? ''),
                'options' => array_map(fn ($o) => Requirements::localized($o), (array) ($field['options'] ?? [])),
                'terms' => filled($field['segment'] ?? null),
            ] : [], array_values((array) ($data['fields'] ?? []))),
            'settings' => (array) ($data['settings'] ?? []) + ['archive' => true, 'blocks' => true],
        ];

        $existing = ContentType::query()->where('handle', $input['handle'])->first();

        if ($existing && $existing->source !== $source) {
            // Made its own by an administrator: the file no longer applies.
            if ($existing->source === 'own:'.$source) {
                return;
            }

            throw new CodeTypeConflict(__('admin.content.errors.code_conflict', ['file' => self::relative($file), 'handle' => $input['handle']]));
        }

        // An administrator may have moved the type to another address.
        if ($existing) {
            $input['prefix'] = $existing->prefix;
        }

        $valid = ContentTypeInput::validate($input, $existing);
        $valid['source'] = $source;

        $existing ? $existing->update($valid) : ContentType::create($valid + ['handle' => $input['handle']]);
    }

    private static function relative(string $file): string
    {
        return ltrim(str_replace([base_path(), (string) config('zeems.plugins.path'), (string) config('zeems.themes.path')], '', $file), '/');
    }
}
