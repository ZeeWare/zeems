<?php

namespace App\Forms;

use Illuminate\Support\Str;

/**
 * One field of a form: what visitors fill in, and how their answer is checked.
 *
 * Types: text, email, tel, url, number, date, textarea, select, radio,
 * checkboxes (several options) and checkbox (one box, such as consent).
 */
final class FormField
{
    public const TYPES = ['text', 'email', 'tel', 'url', 'number', 'date', 'textarea', 'select', 'radio', 'checkboxes', 'checkbox'];

    /** Types with a list of options. */
    public const CHOICES = ['select', 'radio', 'checkboxes'];

    /** Longest answer kept, in characters. */
    public const MAX_TEXT = 500;

    public const MAX_TEXTAREA = 10_000;

    /** @param  array<string, string>  $options  value => label */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type = 'text',
        public readonly bool $required = false,
        public readonly array $options = [],
        public readonly string $placeholder = '',
        public readonly string $hint = '',
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $type = in_array($data['type'] ?? null, self::TYPES, true) ? $data['type'] : 'text';
        $options = [];

        foreach ((array) ($data['options'] ?? []) as $value => $label) {
            $options[(string) $value] = (string) $label;
        }

        return new self(
            key: (string) ($data['key'] ?? ''),
            label: (string) ($data['label'] ?? ''),
            type: $type,
            required: (bool) ($data['required'] ?? false),
            options: in_array($type, self::CHOICES, true) ? $options : [],
            placeholder: (string) ($data['placeholder'] ?? ''),
            hint: (string) ($data['hint'] ?? ''),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'required' => $this->required,
            'options' => $this->options,
            'placeholder' => $this->placeholder,
            'hint' => $this->hint,
        ], fn ($value) => $value !== '' && $value !== [] && $value !== false) + ['required' => false];
    }

    /** The HTML input type for single-line fields. */
    public function inputType(): string
    {
        return in_array($this->type, ['email', 'tel', 'url', 'number', 'date'], true) ? $this->type : 'text';
    }

    /** What browsers fill in for the visitor, from the field's type and key. */
    public function autocomplete(): ?string
    {
        return match (true) {
            $this->type === 'email' => 'email',
            $this->type === 'tel' => 'tel',
            in_array($this->key, ['name', 'full_name', 'namn'], true) => 'name',
            in_array($this->key, ['company', 'organization', 'foretag'], true) => 'organization',
            default => null,
        };
    }

    /**
     * Checks a visitor's answer.
     *
     * @return array{0: mixed, 1: string|null} The clean value, and an error message if it is not valid.
     */
    public function check(mixed $value): array
    {
        if ($this->type === 'checkbox') {
            $checked = filter_var(is_array($value) ? false : $value, FILTER_VALIDATE_BOOLEAN);

            return [$checked, $this->required && ! $checked ? __('front.forms.errors.required') : null];
        }

        if ($this->type === 'checkboxes') {
            $chosen = array_values(array_unique(array_filter(
                array_map(fn ($v) => is_scalar($v) ? (string) $v : '', is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value])),
                fn ($v) => $v !== '',
            )));

            if (array_diff($chosen, array_map('strval', array_keys($this->options))) !== []) {
                return [[], __('front.forms.errors.option')];
            }

            return [$chosen, $this->required && $chosen === [] ? __('front.forms.errors.required') : null];
        }

        $text = is_scalar($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : '';

        if ($this->type !== 'textarea') {
            $text = trim(preg_replace('/\s+/u', ' ', $text));
        }

        if ($text === '') {
            return ['', $this->required ? __('front.forms.errors.required') : null];
        }

        $max = $this->type === 'textarea' ? self::MAX_TEXTAREA : self::MAX_TEXT;

        if (mb_strlen($text) > $max) {
            return [Str::limit($text, $max, ''), __('front.forms.errors.too_long', ['max' => $max])];
        }

        $error = match ($this->type) {
            'email' => filter_var($text, FILTER_VALIDATE_EMAIL) ? null : __('front.forms.errors.email'),
            'url' => preg_match('~^https?://[^\s<>"]+$~i', $text) ? null : __('front.forms.errors.url'),
            'number' => is_numeric(str_replace(',', '.', $text)) ? null : __('front.forms.errors.number'),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) && checkdate((int) substr($text, 5, 2), (int) substr($text, 8, 2), (int) substr($text, 0, 4))
                ? null : __('front.forms.errors.date'),
            'tel' => preg_match('/^[0-9+()\-.\s\/]{5,40}$/', $text) ? null : __('front.forms.errors.tel'),
            'select', 'radio' => array_key_exists($text, $this->options) ? null : __('front.forms.errors.option'),
            default => null,
        };

        return [$text, $error];
    }

    /** An answer as text, for the admin, e-mails and CSV files. */
    public function display(mixed $value): string
    {
        return match (true) {
            $this->type === 'checkbox' => $value ? __('front.yes') : '',
            is_array($value) => implode(', ', array_map(fn ($v) => $this->options[(string) $v] ?? (string) $v, $value)),
            in_array($this->type, ['select', 'radio'], true) => $this->options[(string) $value] ?? (string) $value,
            default => is_scalar($value) ? (string) $value : '',
        };
    }

    /** A JSON Schema for the answer, for the API and the MCP server. */
    public function jsonSchema(): array
    {
        $schema = match ($this->type) {
            'checkbox' => ['type' => 'boolean'],
            'checkboxes' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_map('strval', array_keys($this->options))]],
            'select', 'radio' => ['type' => 'string', 'enum' => array_map('strval', array_keys($this->options))],
            'email' => ['type' => 'string', 'format' => 'email'],
            'url' => ['type' => 'string', 'format' => 'uri'],
            'date' => ['type' => 'string', 'format' => 'date'],
            'textarea' => ['type' => 'string', 'maxLength' => self::MAX_TEXTAREA],
            default => ['type' => 'string', 'maxLength' => self::MAX_TEXT],
        };

        return ['title' => $this->label] + $schema;
    }
}
