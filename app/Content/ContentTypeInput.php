<?php

namespace App\Content;

use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Page;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checks a content type as the admin sends it: names, address, settings and
 * the list of fields.
 */
final class ContentTypeInput
{
    public const HANDLE_PATTERN = '/^[a-z][a-z0-9_]{0,49}$/';

    /**
     * @param  array<string, mixed>  $input
     * @return array{handle?: string, name: string, name_plural: string, prefix: string, fields: list<array<string, mixed>>, settings: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public static function validate(array $input, ?ContentType $type = null): array
    {
        $input['prefix'] = strtolower(trim((string) ($input['prefix'] ?? ''), '/ '));
        $fields = array_values(array_filter((array) ($input['fields'] ?? []), fn ($f) => is_array($f) && (filled($f['key'] ?? null) || filled($f['label'] ?? null))));
        $input['fields'] = $fields;

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'name_plural' => ['required', 'string', 'max:100'],
            'prefix' => [
                'required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn([...Page::RESERVED_SLUGS, ...Languages::prefixes()]),
                // Not the address of a page or another type in the main language.
                function ($attribute, $value, $fail) use ($type) {
                    if (Page::query()->where('locale', Languages::defaultCode())->where('slug', $value)->exists()) {
                        $fail(__('admin.content.errors.prefix_is_page'));
                    } elseif (self::prefixTaken($value, Languages::defaultCode(), $type)) {
                        $fail(__('validation.unique', ['attribute' => __('admin.pages.address')]));
                    }
                },
            ],
            'fields' => ['array', 'max:50'],
            'fields.*.key' => ['required', 'string', 'regex:'.Field::KEY_PATTERN, 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', Rule::in(Field::TYPES)],
            'fields.*.hint' => ['nullable', 'string', 'max:300'],
            'fields.*.schema' => ['nullable', 'string', 'regex:'.Field::SCHEMA_PATTERN],
            'fields.*.options' => ['nullable'],
            'fields.*.target' => ['nullable', 'string', Rule::in([...array_map(fn ($t) => $t->handle, ContentType::cached()), $type?->handle ?? ($input['handle'] ?? '')])],
            'fields.*.segment' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'not_in:page,feed.xml', 'distinct'],
            'settings.per_page' => ['nullable', 'integer', 'between:1,100'],
            'settings.sort_direction' => ['nullable', 'in:asc,desc'],
            'settings.schema_type' => ['nullable', Rule::in(ContentType::SCHEMA_TYPES)],
        ];

        if ($type === null) {
            $rules['handle'] = ['required', 'string', 'regex:'.self::HANDLE_PATTERN, Rule::unique('content_types', 'handle')];
        }

        $data = Validator::make($input, $rules, [], [
            'fields.*.key' => __('admin.content.field_key'),
            'fields.*.label' => __('admin.content.field_label'),
            'fields.*.segment' => __('admin.content.field_segment'),
        ])->validate();

        $clean = [];
        foreach ($fields as $i => $field) {
            $options = self::options($field['options'] ?? null);

            if ($field['type'] === 'select' && $options === []) {
                throw ValidationException::withMessages(["fields.$i.options" => __('admin.content.errors.options', ['field' => $field['label']])]);
            }

            if ($field['type'] === 'entry' && blank($field['target'] ?? null)) {
                throw ValidationException::withMessages(["fields.$i.target" => __('admin.content.errors.target', ['field' => $field['label']])]);
            }

            $subfields = $field['type'] === 'group' ? self::subfields($field['fields'] ?? $field['subfields'] ?? null, $i, $field['label']) : [];

            $terms = in_array($field['type'], Field::TERM_TYPES, true) && filter_var($field['terms'] ?? false, FILTER_VALIDATE_BOOL);

            $clean[] = Field::fromArray([
                'key' => $field['key'],
                'type' => $field['type'],
                'label' => trim($field['label']),
                'required' => filter_var($field['required'] ?? false, FILTER_VALIDATE_BOOL),
                'shared' => filter_var($field['shared'] ?? false, FILTER_VALIDATE_BOOL),
                'hint' => trim((string) ($field['hint'] ?? '')),
                'options' => $options,
                'schema' => filled($field['schema'] ?? null) ? $field['schema'] : null,
                'target' => $field['target'] ?? null,
                'multiple' => filter_var($field['multiple'] ?? false, FILTER_VALIDATE_BOOL),
                'segment' => $terms ? ($field['segment'] ?? null ?: Str::slug($field['label'])) : null,
                'fields' => $subfields,
            ])->toArray();
        }

        $settings = (array) ($input['settings'] ?? []);
        $keys = array_column($clean, 'key');
        $sortBy = (string) ($settings['sort_by'] ?? 'published_at');

        $result = [
            'name' => trim($data['name']),
            'name_plural' => trim($data['name_plural']),
            'prefix' => $data['prefix'],
            'fields' => $clean,
            'settings' => [
                'blocks' => filter_var($settings['blocks'] ?? ContentType::DEFAULTS['blocks'], FILTER_VALIDATE_BOOL),
                'archive' => filter_var($settings['archive'] ?? ContentType::DEFAULTS['archive'], FILTER_VALIDATE_BOOL),
                'per_page' => (int) ($settings['per_page'] ?? ContentType::DEFAULTS['per_page']),
                'sort_by' => in_array($sortBy, ['published_at', 'title', ...$keys], true) ? $sortBy : 'published_at',
                'sort_direction' => ($settings['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc',
                'hide_past' => filter_var($settings['hide_past'] ?? ContentType::DEFAULTS['hide_past'], FILTER_VALIDATE_BOOL),
                'feed' => filter_var($settings['feed'] ?? ContentType::DEFAULTS['feed'], FILTER_VALIDATE_BOOL),
                'translatable' => filter_var($settings['translatable'] ?? ContentType::DEFAULTS['translatable'], FILTER_VALIDATE_BOOL),
                'schema_type' => $settings['schema_type'] ?? null ?: null,
            ],
        ];

        if ($type === null) {
            $result['handle'] = $data['handle'];
        }

        if (array_key_exists('languages', $input)) {
            $result['languages'] = self::languages((array) $input['languages'], $data['prefix'], $type, $clean);
        }

        return $result;
    }

    /**
     * The type's address, names and fields in the other languages. Empty
     * values mean the main language's.
     *
     * @param  list<array<string, mixed>>  $fields  The type's fields, as saved.
     * @return array<string, array{prefix?: string, name?: string, name_plural?: string, fields?: array<string, array<string, mixed>>}>
     */
    public static function languages(array $input, string $mainPrefix, ?ContentType $type = null, array $fields = []): array
    {
        $languages = (array) ($type?->languages ?? []);

        foreach (Languages::all() as $code => $language) {
            if ($language->isDefault || ! is_array($input[$code] ?? null)) {
                continue;
            }

            $row = $input[$code];
            $prefix = strtolower(trim((string) ($row['prefix'] ?? ''), '/ '));
            $field = "languages.$code.prefix";

            if ($prefix !== '') {
                if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $prefix) || strlen($prefix) > 100 || in_array($prefix, Page::RESERVED_SLUGS, true)) {
                    throw ValidationException::withMessages([$field => __('validation.regex', ['attribute' => __('admin.pages.address').' ('.$language->name.')'])]);
                }
                if (self::prefixTaken($prefix, $code, $type) || Page::query()->where('locale', $code)->where('slug', $prefix)->exists()) {
                    throw ValidationException::withMessages([$field => __('validation.unique', ['attribute' => __('admin.pages.address').' ('.$language->name.')'])]);
                }
            }

            $clean = array_filter([
                'prefix' => $prefix !== $mainPrefix ? $prefix : '',
                'name' => mb_substr(trim((string) ($row['name'] ?? '')), 0, 100),
                'name_plural' => mb_substr(trim((string) ($row['name_plural'] ?? '')), 0, 100),
                'fields' => self::fieldTranslations((array) ($row['fields'] ?? []), $fields, $code, $language->name),
            ], fn ($value) => $value !== '' && $value !== []);

            if ($clean === []) {
                unset($languages[$code]);
            } else {
                $languages[$code] = $clean;
            }
        }

        return $languages;
    }

    /**
     * Field labels, address segments and choice labels in a language.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, array{label?: string, segment?: string, options?: array<string, string>}>
     */
    private static function fieldTranslations(array $input, array $fields, string $code, string $languageName): array
    {
        $result = [];
        $segments = [];

        foreach ($fields as $field) {
            $key = $field['key'];
            $row = (array) ($input[$key] ?? []);
            $clean = [];

            if (filled($label = mb_substr(trim((string) ($row['label'] ?? '')), 0, 100))) {
                $clean['label'] = $label;
            }

            $segment = strtolower(trim((string) ($row['segment'] ?? ''), '/ '));
            if ($segment !== '' && filled($field['segment'] ?? null)) {
                if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $segment) || in_array($segment, ['page', 'feed.xml'], true) || isset($segments[$segment])) {
                    throw ValidationException::withMessages(["languages.$code.fields.$key.segment" => __('admin.content.errors.segment', ['segment' => $segment, 'language' => $languageName])]);
                }
                $segments[$segment] = true;
                if ($segment !== $field['segment']) {
                    $clean['segment'] = $segment;
                }
            }

            if (($field['type'] ?? null) === 'select') {
                $options = array_intersect_key(self::options($row['options'] ?? []), (array) ($field['options'] ?? []));
                if ($options !== []) {
                    $clean['options'] = $options;
                }
            }

            if ($clean !== []) {
                $result[$key] = $clean;
            }
        }

        return $result;
    }

    /** Another type has this address in the language. */
    private static function prefixTaken(string $prefix, string $code, ?ContentType $type): bool
    {
        foreach (ContentType::query()->when($type, fn ($q) => $q->whereKeyNot($type->id))->get() as $other) {
            if ($other->prefixFor($code) === $prefix) {
                return true;
            }
        }

        return false;
    }

    /**
     * The fields of a group: a list (from a file or an import), or text with
     * one per line as "key | Label | type | schema.org property".
     *
     * @return list<array<string, mixed>>
     */
    public static function subfields(mixed $value, int|string $index, string $label): array
    {
        $lines = is_array($value) ? $value : array_filter(array_map('trim', preg_split('/\R/', (string) $value)));
        $subfields = [];

        foreach ($lines as $line) {
            $parts = is_array($line) ? [$line['key'] ?? '', $line['label'] ?? '', $line['type'] ?? 'text', $line['schema'] ?? ''] : array_map('trim', explode('|', $line));
            [$key, $subLabel, $type, $schema] = array_pad($parts, 4, '');
            $type = $type ?: 'text';

            if (! preg_match(Field::KEY_PATTERN, (string) $key) || ! in_array($type, Field::SUBFIELD_TYPES, true)
                || ($schema !== '' && ! preg_match(Field::SCHEMA_PATTERN, (string) $schema)) || isset($subfields[$key])) {
                throw ValidationException::withMessages(["fields.$index.fields" => __('admin.content.errors.subfield', ['field' => $label, 'line' => is_array($line) ? json_encode($line) : $line])]);
            }

            $subfields[$key] = array_filter(['key' => $key, 'label' => $subLabel ?: $key, 'type' => $type, 'schema' => $schema ?: null]);
        }

        if ($subfields === []) {
            throw ValidationException::withMessages(["fields.$index.fields" => __('admin.content.errors.no_subfields', ['field' => $label])]);
        }

        return array_values($subfields);
    }

    /** A group's fields as the form shows them. */
    public static function subfieldsText(array $subfields): string
    {
        return implode("\n", array_map(fn ($s) => implode(' | ', array_filter([$s['key'], $s['label'] ?? '', $s['type'] ?? 'text', $s['schema'] ?? null])), $subfields));
    }

    /**
     * Options for a select field: an array, or text with one per line as
     * "value|Label" (or just "Label").
     *
     * @return array<string, string>
     */
    public static function options(mixed $value): array
    {
        if (is_array($value)) {
            return array_filter(array_map(fn ($label) => trim((string) $label), $value), fn ($label) => $label !== '');
        }

        $options = [];
        foreach (preg_split('/\R/', (string) $value) as $line) {
            if (($line = trim($line)) === '') {
                continue;
            }

            [$key, $label] = str_contains($line, '|') ? array_map('trim', explode('|', $line, 2)) : [Str::slug($line, '_'), $line];
            if ($key !== '' && $label !== '') {
                $options[$key] = $label;
            }
        }

        return $options;
    }

    /** Options as the form shows them: "value|Label" per line. */
    public static function optionsText(array $options): string
    {
        return implode("\n", array_map(fn ($key, $label) => "{$key}|{$label}", array_keys($options), $options));
    }
}
