<?php

namespace App\Languages;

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
        ];
    }
}
