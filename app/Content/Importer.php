<?php

namespace App\Content;

use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Reads an export (see Exporter) into this site. Types and entries are
 * matched by handle and by slug: new ones are created, existing ones are
 * left alone unless updating is asked for. Everything is checked with the
 * same rules as in the admin, as the person importing. Links between
 * entries are restored once every entry is in place.
 */
final class Importer
{
    /** @var array{types_created: int, types_updated: int, types_skipped: int, entries_created: int, entries_updated: int, entries_skipped: int, errors: list<string>} */
    private array $report = [
        'types_created' => 0, 'types_updated' => 0, 'types_skipped' => 0,
        'entries_created' => 0, 'entries_updated' => 0, 'entries_skipped' => 0,
        'errors' => [],
    ];

    public function __construct(
        private readonly User $user,
        private readonly bool $updateTypes = false,
        private readonly bool $updateEntries = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data  A decoded export.
     * @return array{types_created: int, types_updated: int, types_skipped: int, entries_created: int, entries_updated: int, entries_skipped: int, errors: list<string>}
     */
    public function import(array $data): array
    {
        if (($data['zeems_export'] ?? null) !== Exporter::FORMAT || ! is_array($data['content_types'] ?? null)) {
            throw ValidationException::withMessages(['file' => __('admin.content.import.not_an_export')]);
        }

        $this->importTypes(array_values(array_filter($data['content_types'], 'is_array')));
        $this->importEntries(array_values(array_filter((array) ($data['entries'] ?? []), 'is_array')));

        ContentType::flushCache();

        return $this->report;
    }

    /** @param  list<array<string, mixed>>  $types */
    private function importTypes(array $types): void
    {
        // A type can link to one that comes later in the file: try those again,
        // as long as each round gets further.
        $pending = $types;

        while ($pending !== []) {
            $failed = [];
            $errors = [];

            foreach ($pending as $type) {
                try {
                    $this->importType($type);
                } catch (ValidationException $e) {
                    $failed[] = $type;
                    $errors[] = __('admin.content.import.type_failed', ['type' => $type['handle'] ?? '?', 'errors' => self::messages($e)]);
                }
            }

            ContentType::flushCache();

            if (count($failed) === count($pending)) {
                array_push($this->report['errors'], ...$errors);

                return;
            }

            $pending = $failed;
        }
    }

    private function importType(array $type): void
    {
        $handle = (string) ($type['handle'] ?? '');
        $existing = ContentType::query()->where('handle', $handle)->first();

        if ($existing && (! $this->updateTypes || $existing->isLocked())) {
            $this->report['types_skipped']++;

            return;
        }

        $input = [
            'handle' => $handle,
            'name' => $type['name'] ?? '',
            'name_plural' => $type['name_plural'] ?? '',
            'prefix' => $existing?->prefix ?? ($type['prefix'] ?? ''),
            'fields' => array_map(fn ($f) => is_array($f) ? $f + ['terms' => filled($f['segment'] ?? null)] : [], (array) ($type['fields'] ?? [])),
            'settings' => (array) ($type['settings'] ?? []),
        ];

        if (is_array($type['languages'] ?? null)) {
            $input['languages'] = $type['languages'];
        }

        $valid = ContentTypeInput::validate($input, $existing);

        if ($existing) {
            $existing->update($valid);
            $this->report['types_updated']++;
        } else {
            ContentType::create($valid);
            $this->report['types_created']++;
        }
    }

    /** @param  list<array<string, mixed>>  $entries */
    private function importEntries(array $entries): void
    {
        $types = collect(ContentType::cached())->keyBy('handle');
        $links = [];

        foreach ($entries as $i => $item) {
            $type = $types[$item['type'] ?? ''] ?? null;
            $label = ($item['type'] ?? '?').':'.($item['slug'] ?? $item['title'] ?? '#'.($i + 1));

            if (! $type) {
                $this->report['errors'][] = __('admin.content.import.no_type', ['entry' => $label]);

                continue;
            }

            // In the main language when the file does not say; skipped when the site lacks the language.
            $locale = is_string($item['locale'] ?? null) ? $item['locale'] : Languages::defaultCode();
            if (Languages::find($locale) === null) {
                $this->report['errors'][] = __('admin.content.import.no_language', ['entry' => $label, 'language' => $locale]);

                continue;
            }
            $item['locale'] = $locale;

            $existing = isset($item['slug']) ? $type->entries()->where('locale', $locale)->where('slug', $item['slug'])->first() : null;

            if ($existing && ! $this->updateEntries) {
                $this->report['entries_skipped']++;

                continue;
            }

            // Links are set once every entry exists.
            $fields = (array) ($item['fields'] ?? []);
            foreach ($type->fieldList() as $field) {
                if ($field->type === 'entry' && array_key_exists($field->key, $fields)) {
                    $links[] = ['type' => $type, 'slug' => null, 'locale' => $locale, 'field' => $field, 'refs' => $fields[$field->key], 'label' => $label];
                    unset($fields[$field->key]);
                }
            }

            try {
                $data = EntryInput::validate(['fields' => $fields] + $item, $this->user, $type, $existing);
                $author = User::query()->where('email', $item['author'] ?? '')->value('id') ?? $this->user->id;
                $entry = $existing
                    ? tap($existing)->update($data)
                    : $type->entries()->create($data + ['author_id' => $author] + self::group($item, $type));
                $this->report[$existing ? 'entries_updated' : 'entries_created']++;

                foreach ($links as &$link) {
                    if ($link['label'] === $label && $link['slug'] === null) {
                        $link['slug'] = $entry->slug;
                    }
                }
                unset($link);
            } catch (ValidationException $e) {
                $this->report['errors'][] = __('admin.content.import.entry_failed', ['entry' => $label, 'errors' => self::messages($e)]);
                $links = array_values(array_filter($links, fn ($l) => $l['label'] !== $label));
            } catch (Throwable $e) {
                $this->report['errors'][] = __('admin.content.import.entry_failed', ['entry' => $label, 'errors' => $e->getMessage()]);
                $links = array_values(array_filter($links, fn ($l) => $l['label'] !== $label));
            }
        }

        $this->restoreLinks($links, $types->all());
    }

    /** @param  list<array{type: ContentType, slug: ?string, field: Field, refs: mixed, label: string}>  $links */
    private function restoreLinks(array $links, array $types): void
    {
        foreach ($links as $link) {
            $ids = [];

            foreach ((array) $link['refs'] as $ref) {
                [$handle, $slug] = array_pad(explode(':', (string) $ref, 2), 2, '');
                [$slug, $locale] = array_pad(explode('@', $slug, 2), 2, Languages::defaultCode());
                $target = $types[$handle] ?? null;
                $id = $target && $handle === $link['field']->target ? $target->entries()->where('locale', $locale)->where('slug', $slug)->value('id') : null;

                if ($id === null) {
                    $this->report['errors'][] = __('admin.content.import.link_missing', ['entry' => $link['label'], 'field' => $link['field']->label, 'ref' => $ref]);

                    continue;
                }

                $ids[] = $id;
            }

            $entry = $link['type']->entries()->where('locale', $link['locale'])->where('slug', $link['slug'])->first();
            if ($entry) {
                $fields = (array) $entry->fields;
                $fields[$link['field']->key] = $link['field']->multiple ? $ids : ($ids[0] ?? null);
                $entry->update(['fields' => $fields]);
            }
        }
    }

    /** The translation group from the file, unless another type already uses it. @return array<string, string> */
    private static function group(array $item, ContentType $type): array
    {
        $group = $item['translation_group'] ?? null;

        if (! is_string($group) || ! Str::isUuid($group)
            || Entry::query()->where('translation_group', $group)->where(fn ($q) => $q->where('content_type_id', '!=', $type->id)->orWhere('locale', $item['locale']))->exists()) {
            return [];
        }

        return ['translation_group' => $group];
    }

    private static function messages(ValidationException $e): string
    {
        return implode(' ', array_merge(...array_values($e->errors())));
    }
}
