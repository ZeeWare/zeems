<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A visitor's answers to a form, by field key. */
class FormSubmission extends Model
{
    protected $fillable = ['form_id', 'data', 'page_url', 'locale', 'user_agent', 'read_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function value(string $key): mixed
    {
        return ((array) $this->data)[$key] ?? null;
    }

    /**
     * The answers with their labels, in the form's order. Answers to fields
     * that have since been removed come last, under their key.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    public function answers(): array
    {
        $data = (array) $this->data;
        $list = [];

        foreach ($this->form?->fieldList() ?? [] as $field) {
            if (array_key_exists($field->key, $data)) {
                $list[] = ['key' => $field->key, 'label' => $field->label, 'value' => $field->display($data[$field->key])];
                unset($data[$field->key]);
            }
        }

        foreach ($data as $key => $value) {
            $list[] = ['key' => (string) $key, 'label' => (string) $key, 'value' => is_array($value) ? implode(', ', $value) : (string) (is_bool($value) ? ($value ? __('front.yes') : '') : $value)];
        }

        return $list;
    }

    /** A line for lists: the first answers. */
    public function summary(int $length = 90): string
    {
        $parts = array_filter(array_map(fn ($a) => $a['value'], array_slice($this->answers(), 0, 3)), fn ($v) => $v !== '');

        return \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', implode(' · ', $parts)), $length);
    }

    protected function getJsonCastFlags($key)
    {
        return parent::getJsonCastFlags($key) | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    }
}
