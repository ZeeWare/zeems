<?php

namespace App\Forms;

use App\Models\Form;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A form's name, fields and settings, from the admin or the MCP server,
 * checked and ready to save.
 */
final class FormInput
{
    /** Keys ZeeMS uses itself, and keys that would confuse PHP. */
    private const RESERVED_KEYS = ['_token', '_method'];

    /**
     * @param  array<string, mixed>  $input  name, handle, fields (list of arrays), settings
     * @return array{name: string, handle: string, fields: list<array<string, mixed>>, settings: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public static function validate(array $input, ?Form $form = null): array
    {
        $input['handle'] = Str::slug((string) ($input['handle'] ?? '')) ?: Form::uniqueHandle((string) ($input['name'] ?? ''), $form?->id);
        $settings = (array) ($input['settings'] ?? []);

        $data = Validator::make($input + ['settings' => $settings], [
            'name' => ['required', 'string', 'max:120'],
            'handle' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::unique('forms', 'handle')->ignore($form?->id)],
            'fields' => ['required', 'array', 'min:1', 'max:50'],
            'settings.submit_label' => ['nullable', 'string', 'max:60'],
            'settings.success_message' => ['nullable', 'string', 'max:500'],
            'settings.redirect_url' => ['nullable', 'string', 'max:500', 'regex:~^(/[^/\s]*|https://)\S*$~i'],
            'settings.notify' => ['nullable', 'string', 'max:1000', function ($attribute, $value, $fail) {
                foreach (array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $value))) as $address) {
                    if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                        $fail(__('forms.errors.email', ['address' => $address]));
                    }
                }
            }],
            'settings.webhook_url' => ['nullable', 'url:https,http', 'max:500'],
            'settings.action' => ['nullable', 'url:https', 'max:500'],
            'settings.retention_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ], [], [
            'name' => __('forms.name'),
            'handle' => __('forms.handle'),
            'fields' => __('forms.fields'),
            'settings.redirect_url' => __('forms.redirect_url'),
            'settings.webhook_url' => __('forms.webhook_url'),
            'settings.action' => __('forms.action'),
            'settings.retention_days' => __('forms.retention_days'),
        ])->validate();

        return [
            'name' => trim($data['name']),
            'handle' => $data['handle'],
            'fields' => self::fields($input['fields']),
            'settings' => [
                'submit_label' => self::text($settings['submit_label'] ?? null),
                'success_message' => self::text($settings['success_message'] ?? null),
                'redirect_url' => self::text($settings['redirect_url'] ?? null),
                'notify' => implode(', ', array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) ($settings['notify'] ?? ''))))) ?: null,
                'webhook_url' => self::text($settings['webhook_url'] ?? null),
                'action' => self::text($settings['action'] ?? null),
                'store' => filter_var($settings['store'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'retention_days' => (int) ($settings['retention_days'] ?? 0),
            ],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private static function fields(array $rows): array
    {
        $fields = [];
        $errors = [];
        $keys = [];

        foreach (array_values($rows) as $i => $row) {
            $row = (array) $row;
            $label = trim((string) ($row['label'] ?? ''));
            $key = Str::lower(trim((string) ($row['key'] ?? ''))) ?: Str::slug($label, '_');
            $type = (string) ($row['type'] ?? 'text');

            if ($label === '' && trim((string) ($row['key'] ?? '')) === '') {
                continue; // An empty row.
            }

            if ($label === '' || mb_strlen($label) > 200) {
                $errors["fields.$i.label"] = __('forms.errors.label');
            }

            if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) || in_array($key, self::RESERVED_KEYS, true) || str_starts_with($key, '_zeems')) {
                $errors["fields.$i.key"] = __('forms.errors.key');
            } elseif (isset($keys[$key])) {
                $errors["fields.$i.key"] = __('forms.errors.key_taken', ['key' => $key]);
            }

            if (! in_array($type, FormField::TYPES, true)) {
                $errors["fields.$i.type"] = __('forms.errors.type');
            }

            $options = in_array($type, FormField::CHOICES, true) ? self::options($row['options'] ?? []) : [];

            if (in_array($type, FormField::CHOICES, true) && $options === []) {
                $errors["fields.$i.options"] = __('forms.errors.options');
            }

            $keys[$key] = true;
            $fields[] = FormField::fromArray([
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'required' => filter_var($row['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options' => $options,
                'placeholder' => Str::limit(trim((string) ($row['placeholder'] ?? '')), 200, ''),
                'hint' => Str::limit(trim((string) ($row['hint'] ?? '')), 500, ''),
            ])->toArray();
        }

        if ($fields === [] && $errors === []) {
            $errors['fields'] = __('forms.errors.no_fields');
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $fields;
    }

    /**
     * Options as "value|Label" lines, or just "Label" (the label is the value),
     * or an array of value => label.
     *
     * @return array<string, string>
     */
    public static function options(mixed $input): array
    {
        $options = [];

        if (is_array($input)) {
            foreach ($input as $value => $label) {
                if (is_int($value)) {
                    $value = (string) $label; // A plain list.
                }
                if (trim((string) $label) !== '') {
                    $options[Str::limit(trim((string) $value), 100, '')] = Str::limit(trim((string) $label), 200, '');
                }
            }

            return array_slice($options, 0, 100, true);
        }

        foreach (preg_split('/\R/', (string) $input) as $line) {
            if (trim($line) === '') {
                continue;
            }

            [$value, $label] = str_contains($line, '|') ? array_map('trim', explode('|', $line, 2)) : [trim($line), trim($line)];

            if ($value !== '' && $label !== '') {
                $options[Str::limit($value, 100, '')] = Str::limit($label, 200, '');
            }
        }

        return array_slice($options, 0, 100, true);
    }

    /** @param  array<string, string>  $options */
    public static function optionsText(array $options): string
    {
        return implode("\n", array_map(fn ($value, $label) => (string) $value === $label ? $label : "{$value}|{$label}", array_keys($options), $options));
    }

    private static function text(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }
}
