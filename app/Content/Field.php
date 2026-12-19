<?php

namespace App\Content;

use App\Blocks\Types\TextBlock;
use App\Media\ResponsiveImages;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * A field of a content type, such as an event's start date. Knows how its
 * value is checked, cleaned, shown on the site, described to AI assistants
 * and turned into schema.org data.
 */
final class Field
{
    public const TYPES = ['text', 'textarea', 'markdown', 'number', 'date', 'datetime', 'checkbox', 'select', 'url', 'email', 'image'];

    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';

    /** @param  array<string, string>  $options  For select: value => label. */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly string $hint = '',
        public readonly array $options = [],
        public readonly ?string $schema = null,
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
            schema: is_string($data['schema'] ?? null) && preg_match('/^[a-zA-Z]+$/', $data['schema']) ? $data['schema'] : null,
        );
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
        ], fn ($value) => $value !== null);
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
            default => [$presence],
        };
    }

    /** The value as it is stored, after validation. */
    public function clean(mixed $value): mixed
    {
        if ($this->type === 'checkbox') {
            return filter_var($value, FILTER_VALIDATE_BOOL);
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
        return $value === null || $value === '' || ($this->type === 'checkbox' && $value === false);
    }

    /** The value for a visitor: a formatted date, Markdown as HTML, an image. */
    public function display(mixed $value): HtmlString|string
    {
        if ($this->isEmpty($value)) {
            return '';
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
            default => $value,
        };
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
