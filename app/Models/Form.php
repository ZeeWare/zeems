<?php

namespace App\Models;

use App\Forms\FormField;
use App\Static\StaticSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A form visitors fill in, such as "Contact us". Shown on pages with the
 * form block, and sent to ZeeMS, which stores the answer, e-mails it and
 * calls a webhook. Works in static mode too: the form posts to ZeeMS at its
 * own address (or to another service, with an action URL).
 *
 * Settings: submit_label, success_message, redirect_url, notify (e-mail
 * addresses), webhook_url, store (keep submissions), retention_days and
 * action (send the form somewhere else instead).
 */
class Form extends Model
{
    public const SETTINGS = ['submit_label', 'success_message', 'redirect_url', 'notify', 'webhook_url', 'store', 'retention_days', 'action'];

    protected $fillable = ['name', 'handle', 'fields', 'settings'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'settings' => 'array'];
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    /** @return list<FormField> */
    public function fieldList(): array
    {
        return array_values(array_filter(
            array_map(fn ($field) => FormField::fromArray((array) $field), (array) ($this->fields ?? [])),
            fn (FormField $field) => $field->key !== '' && $field->label !== '',
        ));
    }

    public function field(string $key): ?FormField
    {
        foreach ($this->fieldList() as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        $value = ((array) ($this->settings ?? []))[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    /** Whether answers are kept in the admin. On unless turned off. */
    public function storesSubmissions(): bool
    {
        return (bool) $this->setting('store', true);
    }

    /** @return list<string> */
    public function notifyAddresses(): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/[\s,;]+/', (string) $this->setting('notify', ''))),
            fn ($address) => filter_var($address, FILTER_VALIDATE_EMAIL),
        ));
    }

    /** The first e-mail field: replies to notifications go to the visitor. */
    public function replyToField(): ?FormField
    {
        foreach ($this->fieldList() as $field) {
            if ($field->type === 'email') {
                return $field;
            }
        }

        return null;
    }

    /** Where ZeeMS receives the form, without the address of the site: "/zeems/forms/contact". */
    public function receiverPath(): string
    {
        return '/zeems/forms/'.$this->handle;
    }

    /**
     * Where the form is sent. On the live site that is ZeeMS itself. In a
     * static build it is ZeeMS at its own address (Settings → Forms), since
     * the static host runs no code; or another service, if the form has an
     * action URL of its own.
     */
    public function actionUrl(): string
    {
        if ($action = $this->setting('action')) {
            return (string) $action;
        }

        return \App\Support\Viewer::isStaticBuild() ? self::receiverBase().$this->receiverPath() : url($this->receiverPath());
    }

    /** The address ZeeMS itself answers at, for forms on static sites. */
    public static function receiverBase(): string
    {
        return rtrim((string) (Setting::get('forms.endpoint') ?: Setting::get('site.url') ?: config('app.url')), '/');
    }

    /** True when the form posts to ZeeMS (not to another service). */
    public function postsToZeems(): bool
    {
        return ! $this->setting('action');
    }

    public static function uniqueHandle(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'form';
        $handle = $base;
        $i = 2;

        while (static::query()->where('handle', $handle)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $handle = $base.'-'.$i++;
        }

        return $handle;
    }

    /** Forms for the block's menu, by handle. @return array<string, string> */
    public static function choices(): array
    {
        try {
            return static::query()->orderBy('name')->pluck('name', 'handle')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Remove submissions older than each form keeps them. Returns how many were removed. */
    public static function pruneSubmissions(): int
    {
        $removed = 0;

        foreach (static::query()->get() as $form) {
            $days = (int) $form->setting('retention_days', 0);

            if ($days > 0) {
                $removed += $form->submissions()->where('created_at', '<', now()->subDays($days))->delete();
            }
        }

        return $removed;
    }

    /** Pages that show the form, for the admin. */
    public function pages()
    {
        return Page::query()->where('blocks', 'like', '%"form":"'.$this->handle.'"%')->orderBy('title')->get();
    }

    protected static function booted(): void
    {
        // A form's fields and texts are part of the pages that show it.
        static::saved(fn () => StaticSite::contentChanged());
        static::deleted(fn () => StaticSite::contentChanged());
    }
}
