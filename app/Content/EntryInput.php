<?php

namespace App\Content;

use App\Auth\Permission;
use App\Blocks\BlockRenderer;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\User;
use App\Pages\PageInput;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checks an entry's fields, for the admin and for AI assistants, with the
 * same rules and roles as pages.
 */
final class EntryInput
{
    public const FIELDS = [
        'title', 'slug', 'status', 'published_at', 'fields', 'blocks',
        'meta_title', 'meta_description', 'canonical_url', 'noindex', 'og_image',
    ];

    /**
     * @param  array<string, mixed>  $input  "fields" by key; blocks as JSON text or a list.
     * @return array<string, mixed> The entry's columns, ready to save.
     *
     * @throws ValidationException
     */
    public static function validate(array $input, User $user, ContentType $type, ?Entry $entry = null): array
    {
        // An entry keeps its language; a new one gets the one asked for, or the main language.
        $locale = $entry?->locale ?? $type->contentLocale(Languages::codeOrDefault(is_string($input['locale'] ?? null) ? $input['locale'] : null));

        if (! $user->canWriteLanguage($locale)) {
            throw ValidationException::withMessages(['locale' => __('admin.languages.errors.not_yours', ['name' => Languages::find($locale)?->name ?? $locale])]);
        }

        $input['slug'] = filled($input['slug'] ?? null)
            ? strtolower(trim((string) $input['slug'], '/ '))
            : Entry::uniqueSlug($type, (string) ($input['title'] ?? ''), $entry?->id, $locale);

        if (is_array($input['blocks'] ?? null)) {
            $input['blocks'] = json_encode($input['blocks']);
        }

        $fields = is_array($input['fields'] ?? null) ? $input['fields'] : [];
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(Entry::RESERVED_SLUGS),
                Rule::unique('entries', 'slug')->where('content_type_id', $type->id)->where('locale', $locale)->ignore($entry?->id),
            ],
            'status' => ['required', Rule::in(PageInput::allowedStatuses($user))],
            'published_at' => ['nullable', 'date'],
            'blocks' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'noindex' => ['nullable', 'boolean'],
            'og_image' => ['nullable', 'url', 'max:255'],
        ];
        $attributes = [];

        foreach ($type->fieldList() as $field) {
            if (array_key_exists($field->key, $fields)) {
                $fields[$field->key] = $field->prepare($fields[$field->key]);
            }

            $rules['fields.'.$field->key] = $field->rules();
            $attributes['fields.'.$field->key] = $field->label;

            if ($field->isList()) {
                $rules['fields.'.$field->key.'.*'] = $field->itemRules();
                $attributes['fields.'.$field->key.'.*'] = $field->label;
            }

            foreach ($field->subfields as $sub) {
                $rules['fields.'.$field->key.'.*.'.$sub->key] = $sub->rules();
                $attributes['fields.'.$field->key.'.*.'.$sub->key] = $field->label.' › '.$sub->label;
            }
        }

        // Shared fields are not written in a translation: they are not checked either.
        if (self::mainTranslation($type, $entry, $locale)) {
            foreach ($type->fieldList() as $field) {
                if ($field->shared) {
                    unset($rules['fields.'.$field->key], $rules['fields.'.$field->key.'.*']);
                }
            }
        }

        $data = Validator::make(['fields' => $fields] + $input, $rules, [], $attributes)->validate();

        // Values of fields the type no longer has are kept, so they come back if the field does.
        $values = (array) ($entry?->fields ?? []);
        foreach ($type->fieldList() as $field) {
            $values[$field->key] = $field->clean($fields[$field->key] ?? null);
        }

        // Fields that are the same in every language come from the main language's translation.
        if ($main = self::mainTranslation($type, $entry, $locale)) {
            foreach ($type->fieldList() as $field) {
                if ($field->shared) {
                    $values[$field->key] = $main->field($field->key);
                }
            }
        }
        $data['fields'] = $values;

        $data['blocks'] = $type->hasBlocks()
            ? app(BlockRenderer::class)->sanitize($data['blocks'] ?? null)
            : ($entry?->blocks ?? []);
        $data['noindex'] = filter_var($input['noindex'] ?? false, FILTER_VALIDATE_BOOL);

        if ($entry === null) {
            $data['locale'] = $locale;
        }

        if ($user->cannot(Permission::PAGES_PUBLISH)) {
            $data['published_at'] = $entry?->published_at;
        }

        return $data;
    }

    /** The main language's translation of an entry in another language, if there is one. */
    public static function mainTranslation(ContentType $type, ?Entry $entry, string $locale): ?Entry
    {
        if ($locale === Languages::defaultCode() || $entry === null || ! $entry->translation_group) {
            return null;
        }

        return $type->entries()->where('translation_group', $entry->translation_group)->where('locale', Languages::defaultCode())->first();
    }
}
