<?php

namespace App\Content;

use App\Blocks\Types\TextBlock;
use App\Languages\Languages;
use App\Media\ResponsiveImages;
use App\Models\ContentType;
use App\Models\Entry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Throwable;

/**
 * A field of a content type, such as an event's start date. Knows how its
 * value is checked, cleaned, shown on the site, described to AI assistants
 * and turned into schema.org data.
 */
final class Field
{
    public const TYPES = ['text', 'textarea', 'markdown', 'number', 'date', 'datetime', 'checkbox', 'select', 'url', 'email', 'image', 'entry', 'tags', 'group'];

    /** What the fields of a group can be: plain values, no lists or links. */
    public const SUBFIELD_TYPES = ['text', 'textarea', 'markdown', 'number', 'date', 'datetime', 'checkbox', 'url', 'email', 'image'];

    /** A schema.org property, optionally with the type of its value: "subEvent:Event". */
    public const SCHEMA_PATTERN = '/^[a-zA-Z]{1,50}(:[A-Z][a-zA-Z]{0,49})?$/';

    /** At most this many rows in a group. */
    public const MAX_ROWS = 100;

    /** Types whose values can have their own archive page: /news/category/press. */
    public const TERM_TYPES = ['select', 'tags'];

    /** At most this many tags or linked entries per field. */
    public const MAX_ITEMS = 50;

    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';

    /**
     * @param  array<string, string>  $options  For select: value => label.
     * @param  string|null  $target  For entry: the handle of the content type it links to.
     * @param  bool  $multiple  For entry: link to several entries.
     * @param  string|null  $segment  For select and tags: each value gets an archive at /<prefix>/<segment>/<value>.
     * @param  list<Field>  $subfields  For group: the fields of each row.
     * @param  bool  $shared  The same in every language: set in the main language, followed by translations.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly string $hint = '',
        public readonly array $options = [],
        public readonly ?string $schema = null,
        public readonly ?string $target = null,
        public readonly bool $multiple = false,
        public readonly ?string $segment = null,
        public readonly array $subfields = [],
        public readonly bool $shared = false,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $options = [];
        foreach ((array) ($data['options'] ?? []) as $value => $label) {
            $options[(string) $value] = (string) $label;
        }

        return new self(
            key: (string) ($data['key'] ?? ''),
            type: in_array($data['type'] ?? null, self::TYPES, true) ? $data['type'] : 'text',
            label: (string) ($data['label'] ?? $data['key'] ?? ''),
            required: (bool) ($data['required'] ?? false),
            hint: (string) ($data['hint'] ?? ''),
            options: $options,
            schema: is_string($data['schema'] ?? null) && preg_match(self::SCHEMA_PATTERN, $data['schema']) ? $data['schema'] : null,
            target: ($data['type'] ?? null) === 'entry' && is_string($data['target'] ?? null) ? $data['target'] : null,
            multiple: ($data['type'] ?? null) === 'entry' && (bool) ($data['multiple'] ?? false),
            segment: in_array($data['type'] ?? null, self::TERM_TYPES, true) && is_string($data['segment'] ?? null)
                && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $data['segment']) && $data['segment'] !== 'page' ? $data['segment'] : null,
            subfields: ($data['type'] ?? null) === 'group' ? array_values(array_filter(array_map(
                fn ($sub) => is_array($sub) && in_array($sub['type'] ?? 'text', self::SUBFIELD_TYPES, true) ? self::fromArray($sub) : null,
                (array) ($data['fields'] ?? []),
            ))) : [],
            shared: (bool) ($data['shared'] ?? false),
        );
    }

    /**
     * The field as shown in another language: its label, address segment
     * and choices' labels from the content type's translations.
     *
     * @param  array{label?: string, segment?: string, options?: array<string, string>}  $translation
     */
    public function translated(array $translation): self
    {
        $data = $this->toArray();
        $data['label'] = ($translation['label'] ?? '') ?: $this->label;

        if ($this->segment !== null && filled($translation['segment'] ?? null)) {
            $data['segment'] = $translation['segment'];
        }

        if ($this->type === 'select') {
            foreach ((array) ($translation['options'] ?? []) as $value => $label) {
                if (isset($data['options'][$value]) && filled($label)) {
                    $data['options'][$value] = (string) $label;
                }
            }
        }

        return self::fromArray($data);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'type' => $this->type,
            'label' => $this->label,
            'required' => $this->required ?: null,
            'hint' => $this->hint ?: null,
            'options' => $this->type === 'select' ? $this->options : null,
            'schema' => $this->schema,
            'target' => $this->target,
            'multiple' => $this->multiple ?: null,
            'segment' => $this->segment,
            'fields' => $this->type === 'group' ? array_map(fn (self $sub) => $sub->toArray(), $this->subfields) : null,
            'shared' => $this->shared ?: null,
        ], fn ($value) => $value !== null);
    }

    /** The schema.org property: "subEvent" of "subEvent:Event". */
    public function schemaProperty(): ?string
    {
        return $this->schema !== null ? explode(':', $this->schema)[0] : null;
    }

    /** The schema.org type of the value, if given: "Event" of "subEvent:Event". */
    public function schemaType(): ?string
    {
        return str_contains((string) $this->schema, ':') ? explode(':', $this->schema)[1] : null;
    }

    /**
     * A group's rows, each with its fields' values ready to show.
     *
     * @return list<array<string, array{field: Field, value: mixed, display: HtmlString|string}>>
     */
    public function rows(mixed $value): array
    {
        $rows = [];

        foreach ($this->type === 'group' ? (array) $value : [] as $row) {
            $cells = [];
            foreach ($this->subfields as $sub) {
                $cellValue = ((array) $row)[$sub->key] ?? null;
                $cells[$sub->key] = ['field' => $sub, 'value' => $cellValue, 'display' => $sub->display($cellValue)];
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    /** Whether each value has its own archive page. */
    public function hasTerms(): bool
    {
        return $this->segment !== null;
    }

    /** The content type an entry field links to. */
    public function targetType(): ?ContentType
    {
        foreach ($this->target ? ContentType::cached() : [] as $type) {
            if ($type->handle === $this->target) {
                return $type;
            }
        }

        return null;
    }

    /** Whether the value is a list: tags, or several linked entries. */
    public function isList(): bool
    {
        return $this->type === 'tags' || $this->type === 'group' || ($this->type === 'entry' && $this->multiple);
    }

    /**
     * The value as the form or an AI assistant sends it, before validation:
     * tags as "a, b" become a list, and so do linked entries as "1,2".
     */
    public function prepare(mixed $value): mixed
    {
        if ($this->type === 'tags') {
            $tags = is_array($value) ? $value : preg_split('/\s*,\s*/u', (string) $value);
            $clean = [];

            foreach ($tags as $tag) {
                $tag = is_scalar($tag) ? trim(preg_replace('/\s+/u', ' ', (string) $tag)) : '';
                if ($tag !== '' && ! in_array(mb_strtolower($tag), array_map('mb_strtolower', $clean), true)) {
                    $clean[] = $tag;
                }
            }

            return $clean;
        }

        if ($this->type === 'group') {
            $rows = [];

            foreach (array_values(is_array($value) ? $value : []) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $clean = [];
                foreach ($this->subfields as $sub) {
                    $clean[$sub->key] = $sub->prepare($row[$sub->key] ?? null);
                }

                // Rows left empty in the form are dropped.
                if (array_filter($clean, fn ($v) => $v !== null && $v !== '' && $v !== false && $v !== '0')) {
                    $rows[] = $clean;
                }
            }

            return $rows;
        }

        if ($this->type === 'entry') {
            $ids = is_array($value) ? $value : (is_string($value) && str_contains($value, ',') ? explode(',', $value) : [$value]);
            $ids = array_values(array_unique(array_filter(array_map(fn ($id) => is_numeric($id) ? (int) $id : $id, $ids), fn ($id) => $id !== null && $id !== '' && $id !== 0)));

            return $this->multiple ? $ids : ($ids[0] ?? null);
        }

        return $value;
    }

    /** Rules for each item of a list value. */
    public function itemRules(): array
    {
        return match ($this->type) {
            'tags' => ['string', 'max:60'],
            'entry' => ['integer', $this->existsRule()],
            'group' => ['array'],
            default => [],
        };
    }

    /** Laravel validation rules for the value. */
    public function rules(): array
    {
        $presence = $this->required && $this->type !== 'checkbox' ? 'required' : 'nullable';

        return match ($this->type) {
            'text' => [$presence, 'string', 'max:500'],
            'textarea', 'markdown' => [$presence, 'string', 'max:100000'],
            'number' => [$presence, 'numeric'],
            'date' => [$presence, 'date_format:Y-m-d'],
            'datetime' => [$presence, 'date'],
            'checkbox' => ['nullable', 'boolean'],
            'select' => [$presence, Rule::in(array_map('strval', array_keys($this->options)))],
            'url' => [$presence, 'string', 'max:2048', 'regex:~^(/[^/]|https?://)~i', 'not_regex:/[\s<>"]/'],
            'email' => [$presence, 'email', 'max:255'],
            'image' => [$presence, 'string', 'max:2048', 'regex:~^(/[^/]|https?://)~i', 'not_regex:/[\s<>"]/'],
            'tags' => [$presence, 'array', 'max:'.self::MAX_ITEMS],
            'group' => [$presence, 'array', 'max:'.self::MAX_ROWS],
            'entry' => $this->multiple ? [$presence, 'array', 'max:'.self::MAX_ITEMS] : [$presence, 'integer', $this->existsRule()],
            default => [$presence],
        };
    }

    private function existsRule(): Exists
    {
        return Rule::exists('entries', 'id')->where('content_type_id', $this->targetType()?->id ?? 0);
    }

    /** The value as it is stored, after validation. */
    public function clean(mixed $value): mixed
    {
        if ($this->type === 'checkbox') {
            return filter_var($value, FILTER_VALIDATE_BOOL);
        }

        if ($this->type === 'group') {
            $rows = array_map(fn (array $row) => array_combine(
                array_map(fn (self $sub) => $sub->key, $this->subfields),
                array_map(fn (self $sub) => $sub->clean($row[$sub->key] ?? null), $this->subfields),
            ), (array) $this->prepare($value));

            return $rows === [] ? null : $rows;
        }

        if ($this->isList()) {
            $list = (array) $this->prepare($value);

            return $list === [] ? null : $list;
        }

        if ($this->type === 'entry') {
            return $this->prepare($value);
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return match ($this->type) {
            'text' => trim(preg_replace('/\s+/u', ' ', (string) $value)),
            'textarea', 'markdown' => str_replace("\r\n", "\n", trim((string) $value)),
            'number' => $value + 0,
            'datetime' => Carbon::parse($value)->format('Y-m-d\TH:i'),
            default => trim((string) $value),
        };
    }

    public function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [] || ($this->type === 'checkbox' && $value === false);
    }

    /**
     * The values of a term field as [slug => label]: the select's chosen
     * option, or the tags.
     *
     * @return array<string, string>
     */
    public function terms(mixed $value): array
    {
        $labels = match ($this->type) {
            'select' => $this->isEmpty($value) ? [] : [(string) $value => $this->options[(string) $value] ?? (string) $value],
            'tags' => array_combine(array_map('strval', (array) $value), array_map('strval', (array) $value)),
            default => [],
        };

        $terms = [];
        foreach ($labels as $raw => $label) {
            $terms[self::termSlug($raw)] = $label;
        }

        return $terms;
    }

    public static function termSlug(string $value): string
    {
        return Str::slug($value) ?: substr(md5($value), 0, 8);
    }

    /** The entries a relation field links to, published ones only, in the stored order. */
    public function related(mixed $value): Collection
    {
        $ids = array_values(array_filter((array) $value, 'is_int'));

        if ($ids === [] || $this->type !== 'entry') {
            return collect();
        }

        $found = Entry::query()->with('contentType')->published()->whereIn('id', $ids)->get()->keyBy('id');
        $code = Languages::currentCode();

        // The linked entries in the language being shown: a translation keeps
        // its source's links, and shows the translations of what they point to.
        if ($found->contains(fn (Entry $e) => $e->locale !== $code && $e->contentType->isTranslatable())) {
            $translated = Entry::query()->with('contentType')->published()->where('locale', $code)
                ->whereIn('translation_group', $found->pluck('translation_group')->filter()->all())
                ->get()->keyBy('translation_group');
            $found = $found->map(fn (Entry $e) => $e->locale === $code || ! $e->contentType->isTranslatable() ? $e : ($translated[$e->translation_group] ?? null));
        }

        return collect($ids)->map(fn ($id) => $found[$id] ?? null)->filter()->values();
    }

    /** The value for a visitor: a formatted date, Markdown as HTML, an image. */
    public function display(mixed $value, ?ContentType $type = null): HtmlString|string
    {
        if ($this->isEmpty($value)) {
            return '';
        }

        // Values with their own archive page link to it.
        if ($type && $this->hasTerms()) {
            return new HtmlString(implode(', ', array_map(
                fn ($slug, $label) => '<a href="'.e($type->url().'/'.$this->segment.'/'.$slug).'" rel="tag">'.e($label).'</a>',
                array_keys($terms = $this->terms($value)), $terms,
            )));
        }

        return match ($this->type) {
            'textarea' => new HtmlString(nl2br(e((string) $value))),
            'markdown' => new HtmlString(app(ResponsiveImages::class)->enhance(TextBlock::markdown((string) $value))),
            'number' => self::number($value + 0),
            'date' => $this->date($value, 'LL'),
            'datetime' => $this->date($value, 'LLL'),
            'checkbox' => __('front.yes'),
            'select' => $this->options[(string) $value] ?? (string) $value,
            'url' => new HtmlString('<a href="'.e(str_starts_with($value, '/') ? url($value) : $value).'">'.e(Str::limit(preg_replace('~^https?://(www\.)?~', '', $value), 60)).'</a>'),
            'email' => new HtmlString('<a href="mailto:'.e($value).'">'.e($value).'</a>'),
            'image' => new HtmlString(app(ResponsiveImages::class)->enhance('<img src="'.e($value).'" alt="">')),
            'tags' => implode(', ', (array) $value),
            'group' => new HtmlString(view('content.group', ['field' => $this, 'rows' => $this->rows($value)])->render()),
            'entry' => new HtmlString($this->related($value)->map(fn (Entry $e) => '<a href="'.e($e->url()).'">'.e($e->title).'</a>')->implode(', ')),
            default => (string) $value,
        };
    }

    /** The value in schema.org data: ISO dates, absolute URLs. */
    public function schemaValue(mixed $value): mixed
    {
        if ($this->isEmpty($value)) {
            return null;
        }

        return match ($this->type) {
            'datetime' => Carbon::parse($value)->toIso8601String(),
            'url', 'image' => str_starts_with($value, '/') ? url($value) : $value,
            'markdown' => trim(strip_tags(TextBlock::markdown((string) $value))),
            'select' => $this->options[(string) $value] ?? $value,
            'tags' => implode(', ', (array) $value),
            'entry' => $this->relatedSchema($value),
            'group' => $this->groupSchema($value),
            default => $value,
        };
    }

    /** A group's rows as schema.org things, with the rows' fields that have a property. */
    private function groupSchema(mixed $value): ?array
    {
        $items = [];

        foreach ((array) $value as $row) {
            $item = ['@type' => $this->schemaType() ?? 'Thing'];
            foreach ($this->subfields as $sub) {
                if ($sub->schemaProperty() && ($v = $sub->schemaValue(((array) $row)[$sub->key] ?? null)) !== null) {
                    $item[$sub->schemaProperty()] = $v;
                }
            }

            if (count($item) > 1) {
                $items[] = $item;
            }
        }

        return $items ?: null;
    }

    /** Linked entries as schema.org things: their type's schema type, name and address. */
    private function relatedSchema(mixed $value): mixed
    {
        $items = $this->related($value)->map(fn (Entry $e) => array_filter([
            '@type' => $e->contentType->setting('schema_type') ?: 'Thing',
            'name' => $e->title,
            'url' => $e->url(),
        ]))->all();

        return $items === [] ? null : ($this->multiple ? $items : $items[0]);
    }

    /** The value as plain text, for excerpts and search. */
    public function text(mixed $value): string
    {
        $display = $this->display($value);

        return trim(html_entity_decode(strip_tags((string) $display)));
    }

    /** JSON Schema for the value, for AI assistants. */
    public function jsonSchema(): array
    {
        $schema = match ($this->type) {
            'number' => ['type' => 'number'],
            'checkbox' => ['type' => 'boolean'],
            'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'datetime' => ['type' => 'string', 'description' => 'YYYY-MM-DDTHH:MM, local time'],
            'select' => ['type' => 'string', 'enum' => array_map('strval', array_keys($this->options))],
            'image' => ['type' => 'string', 'description' => 'A path from the media library ("/media/…") or an https:// URL'],
            'url' => ['type' => 'string', 'description' => 'A path on the site or an https:// URL'],
            'markdown' => ['type' => 'string', 'description' => 'Markdown'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Tags'],
            'group' => ['type' => 'array', 'description' => 'Rows, each an object with these keys', 'items' => [
                'type' => 'object',
                'properties' => (object) array_combine(array_map(fn (self $s) => $s->key, $this->subfields), array_map(fn (self $s) => $s->jsonSchema(), $this->subfields)),
            ]],
            'entry' => $this->multiple
                ? ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Ids of entries of the content type "'.$this->target.'" (list_entries)']
                : ['type' => 'integer', 'description' => 'The id of an entry of the content type "'.$this->target.'" (list_entries)'],
            default => ['type' => 'string'],
        };

        $schema['description'] = trim($this->label.'. '.($schema['description'] ?? '').' '.$this->hint);
        $schema['type'] = $this->required ? $schema['type'] : [$schema['type'], 'null'];

        return $schema;
    }

    /** 1 234,50 in Swedish, 1,234.50 in English. */
    public static function number(int|float $number): string
    {
        $decimals = is_float($number) && floor($number) !== $number ? 2 : 0;

        return app()->getLocale() === 'sv'
            ? number_format($number, $decimals, ',', "\u{00A0}")
            : number_format($number, $decimals, '.', ',');
    }

    private function date(mixed $value, string $format): string
    {
        try {
            return Carbon::parse($value)->locale(app()->getLocale())->isoFormat($format);
        } catch (Throwable) {
            return (string) $value;
        }
    }
}
