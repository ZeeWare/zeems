<?php

namespace App\Content;

use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Setting;

/**
 * Content types and their entries as JSON, to move them to another ZeeMS
 * site or keep a copy. Links between entries are written as "type:slug"
 * rather than ids, which differ between sites. Media files are not included:
 * image fields keep their addresses.
 */
final class Exporter
{
    public const FORMAT = 1;

    /**
     * @param  list<string>|null  $handles  The types to export; null for all.
     * @return array<string, mixed>
     */
    public static function export(?array $handles = null, bool $entries = true): array
    {
        $types = ContentType::query()->orderBy('id')
            ->when($handles !== null, fn ($q) => $q->whereIn('handle', $handles))
            ->get();

        $data = [
            'zeems_export' => self::FORMAT,
            'zeems_version' => config('zeems.version'),
            'site' => Setting::get('site.name', config('app.name')),
            'exported_at' => now()->toIso8601String(),
            'content_types' => $types->map(fn (ContentType $type) => [
                'handle' => $type->handle,
                'name' => $type->name,
                'name_plural' => $type->name_plural,
                'prefix' => $type->prefix,
                'fields' => array_values((array) $type->getAttribute('fields')),
                'settings' => array_merge(ContentType::DEFAULTS, (array) $type->settings),
                'languages' => $type->languages ?: null,
            ])->map(fn (array $type) => array_filter($type, fn ($value) => $value !== null))->all(),
            'entries' => [],
        ];

        if (! $entries) {
            return $data;
        }

        $refs = self::refs();

        foreach ($types as $type) {
            $type->entries()->with('author')->orderBy('id')->each(function (Entry $entry) use ($type, $refs, &$data) {
                $fields = (array) $entry->fields;

                foreach ($type->fieldList() as $field) {
                    if ($field->type === 'entry' && isset($fields[$field->key])) {
                        $fields[$field->key] = $field->multiple
                            ? array_values(array_filter(array_map(fn ($id) => $refs[$id] ?? null, (array) $fields[$field->key])))
                            : ($refs[$fields[$field->key]] ?? null);
                    }
                }

                $data['entries'][] = array_filter([
                    'type' => $type->handle,
                    'locale' => $entry->locale,
                    'translation_group' => $entry->translation_group,
                    'title' => $entry->title,
                    'slug' => $entry->slug,
                    'status' => $entry->status,
                    'published_at' => $entry->published_at?->toIso8601String(),
                    'author' => $entry->author?->email,
                    'fields' => $fields,
                    'blocks' => $entry->blocks ?? [],
                    'meta_title' => $entry->meta_title,
                    'meta_description' => $entry->meta_description,
                    'canonical_url' => $entry->canonical_url,
                    'noindex' => $entry->noindex ?: null,
                    'og_image' => $entry->og_image,
                ], fn ($value) => $value !== null);
            });
        }

        return $data;
    }

    /** @return array<int, string> "type:slug" by entry id. */
    /**
     * Links between entries by type and address, since ids differ between
     * sites: "event:spring-concert", or "event:spring-concert@en" for an
     * entry in a language other than the main one.
     */
    private static function refs(): array
    {
        $handles = ContentType::query()->pluck('handle', 'id');
        $main = Languages::defaultCode();

        return Entry::query()->get(['id', 'content_type_id', 'locale', 'slug'])
            ->mapWithKeys(fn (Entry $e) => [$e->id => ($handles[$e->content_type_id] ?? '?').':'.$e->slug.($e->locale !== $main ? '@'.$e->locale : '')])
            ->all();
    }

    public static function filename(): string
    {
        return 'zeems-content-'.now()->format('Y-m-d-His').'.json';
    }
}
