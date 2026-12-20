<?php

namespace App\Languages;

use App\Blocks\BlockRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Pages and entries: each row is one language of something, and its
 * translations share a translation group.
 *
 * @property string|null $locale
 * @property string|null $translation_group
 */
trait Translatable
{
    protected static function bootTranslatable(): void
    {
        static::creating(function ($model) {
            $model->locale = Languages::codeOrDefault($model->locale);
            $model->translation_group ??= (string) Str::uuid();
        });
    }

    /** Only the given language, or the one being shown. */
    public function scopeInLanguage(Builder $query, ?string $code = null): void
    {
        $query->where($query->qualifyColumn('locale'), $code ?? Languages::currentCode());
    }

    public function language(): Language
    {
        return Languages::find($this->locale) ?? Languages::default();
    }

    /**
     * Every language of this, itself included, by language code, in the
     * order of the site's languages.
     *
     * @return array<string, static>
     */
    public function translationSet(bool $publishedOnly = false): array
    {
        if (! $this->translation_group) {
            return [$this->locale ?? Languages::defaultCode() => $this];
        }

        $query = $this->translationQuery();

        if ($publishedOnly) {
            $query->published();
        }

        $found = $query->get()->keyBy('locale');
        $found[$this->locale] ??= $this;
        $sorted = [];

        foreach (Languages::all() as $code => $language) {
            if (isset($found[$code])) {
                $sorted[$code] = $found[$code];
            }
        }

        return $sorted;
    }

    /** The other languages of this. @return Collection<int, static> */
    public function translations(): Collection
    {
        return $this->translationQuery()->whereKeyNot($this->getKey())->get();
    }

    /** This in another language, if it has been translated. */
    public function translation(string $code): ?static
    {
        if ($code === $this->locale) {
            return $this;
        }

        return $this->translation_group ? $this->translationQuery()->where('locale', $code)->first() : null;
    }

    /**
     * For the admin: every language, with this in it if it exists.
     *
     * @param  callable(static): string  $editUrl
     * @return list<array{language: Language, model: ?static, edit: ?string, current: bool}>
     */
    public function adminTranslations(callable $editUrl): array
    {
        $set = $this->exists ? $this->translationSet() : [];
        $rows = [];

        foreach (Languages::all() as $code => $language) {
            $model = $set[$code] ?? null;
            $rows[] = [
                'language' => $language,
                'model' => $model,
                'edit' => $model ? $editUrl($model) : null,
                'current' => $code === ($this->locale ?? Languages::defaultCode()),
            ];
        }

        return $rows;
    }

    /** The translation this was made from, if it still exists. */
    public function source(): ?static
    {
        return $this->translated_from_id ? static::query()->find($this->translated_from_id) : null;
    }

    /**
     * The languages of a list of rows, for the admin's language columns:
     * translation group => language code => row.
     *
     * @param  iterable<static>  $models
     * @return array<string, array<string, static>>
     */
    public static function translationMap(iterable $models): array
    {
        $groups = collect($models)->pluck('translation_group')->filter()->unique()->values()->all();

        if ($groups === []) {
            return [];
        }

        $map = [];
        foreach (static::query()->whereIn('translation_group', $groups)->get() as $row) {
            $map[$row->translation_group][$row->locale] = $row;
        }

        return $map;
    }

    /** Rows of the same group. Entries add their type. */
    protected function translationQuery(): Builder
    {
        return static::query()->where('translation_group', $this->translation_group);
    }

    /**
     * The fields a new translation starts from: a copy of this, as a draft
     * in the other language, linked to this as its source.
     *
     * @return array<string, mixed>
     */
    protected function translationAttributes(string $code): array
    {
        return [
            'locale' => $code,
            'translation_group' => $this->translation_group,
            'translated_from_id' => $this->getKey(),
            'source_updated_at' => $this->updated_at,
            'source_snapshot' => $this->translatableContent(),
        ];
    }

    /**
     * What a translation translates: the text a reader sees. When it changes
     * in the source, the translation may be out of date.
     *
     * @return array<string, mixed>
     */
    abstract public function translatableContent(): array;

    /**
     * Whether the source has changed since this was translated from it, or
     * last marked as up to date.
     */
    public function isOutdated(?self $source = null): bool
    {
        $snapshot = $this->source_snapshot;

        if (! is_array($snapshot) || ! $this->translated_from_id) {
            return false;
        }

        $source ??= $this->source();

        return $source !== null && $source->getKey() === $this->translated_from_id && $source->translatableContent() != $snapshot;
    }

    /**
     * What changed in the source since the translation: the title, SEO
     * fields, fields and blocks, each with its text before and after.
     *
     * @return list<array{part: string, label: string, before: string, after: string}>
     */
    public function sourceChanges(): array
    {
        $source = $this->source();
        $before = (array) ($this->source_snapshot ?? []);

        if ($source === null || $before === []) {
            return [];
        }

        $after = $source->translatableContent();
        $changes = [];
        $text = fn ($value) => is_array($value) ? trim(implode(' ', array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v, $value))) : (string) $value;

        foreach (['title', 'meta_title', 'meta_description'] as $key) {
            if (($before[$key] ?? null) != ($after[$key] ?? null)) {
                $changes[] = ['part' => $key, 'label' => $key, 'before' => (string) ($before[$key] ?? ''), 'after' => (string) ($after[$key] ?? '')];
            }
        }

        foreach (array_unique([...array_keys((array) ($before['fields'] ?? [])), ...array_keys((array) ($after['fields'] ?? []))]) as $key) {
            $old = $before['fields'][$key] ?? null;
            $new = $after['fields'][$key] ?? null;

            if ($old != $new) {
                $changes[] = ['part' => 'field', 'label' => (string) $key, 'before' => $text($old), 'after' => $text($new)];
            }
        }

        // Blocks by id, as the translation keeps its source's block ids.
        $renderer = app(BlockRenderer::class);
        $oldBlocks = collect((array) ($before['blocks'] ?? []))->keyBy(fn ($b, $i) => $b['id'] ?? 'at-'.$i);
        $newBlocks = collect((array) ($after['blocks'] ?? []))->keyBy(fn ($b, $i) => $b['id'] ?? 'at-'.$i);

        foreach ($newBlocks->keys()->merge($oldBlocks->keys())->unique() as $id) {
            $old = $oldBlocks[$id] ?? null;
            $new = $newBlocks[$id] ?? null;

            if ($old != $new) {
                $changes[] = [
                    'part' => 'block',
                    'label' => (string) (($new ?? $old)['type'] ?? 'block'),
                    'before' => $old ? $renderer->text([$old]) : '',
                    'after' => $new ? $renderer->text([$new]) : '',
                ];
            }
        }

        return $changes;
    }

    /** The source's changes have been translated: it is up to date again. */
    public function markUpToDate(): void
    {
        if ($source = $this->source()) {
            $this->forceFill(['source_snapshot' => $source->translatableContent(), 'source_updated_at' => $source->updated_at])->save();
        }
    }
}
