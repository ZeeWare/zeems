<?php

namespace App\Models;

use App\Blocks\BlockRenderer;
use App\Content\Field;
use App\Languages\Language;
use App\Languages\Languages;
use App\Languages\Translatable;
use App\Plugins\Hooks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * An entry of a content type, such as one event. Like a page, with a title,
 * an address, a status, blocks and SEO fields, plus the type's fields.
 *
 * In themes: $entry->field('start') is the stored value,
 * $entry->display('start') the value formatted for visitors, and
 * $entry->fieldList() every filled-in field with its label.
 */
class Entry extends Model
{
    use Translatable;

    /** Not usable as a slug: /<prefix>/page/2 is the archive's second page. */
    public const RESERVED_SLUGS = ['page'];

    protected $fillable = [
        'content_type_id', 'title', 'slug', 'status', 'published_at', 'author_id', 'fields', 'blocks',
        'meta_title', 'meta_description', 'canonical_url', 'noindex', 'og_image',
        'locale', 'translation_group', 'translated_from_id', 'source_updated_at', 'source_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'blocks' => 'array',
            'noindex' => 'boolean',
            'published_at' => 'datetime',
            'source_updated_at' => 'datetime',
            'source_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Entry $entry) {
            if ($entry->status === Page::STATUS_PUBLISHED && ! $entry->published_at) {
                $entry->published_at = now();
            }
        });

        // Fields that are the same in every language follow the main language.
        static::saved(function (Entry $entry) {
            if ($entry->locale === Languages::defaultCode() && $entry->wasChanged('fields')) {
                $entry->syncSharedFields();
            }
        });

        static::updated(function (Entry $entry) {
            if ($entry->wasChanged('slug') && $entry->getOriginal('slug') && $entry->contentType) {
                $language = $entry->language();
                Redirect::remember($language->path('/'.$entry->contentType->prefixFor($language->code).'/'.$entry->getOriginal('slug')), $entry->path());
            }
        });
    }

    public function contentType(): BelongsTo
    {
        return $this->belongsTo(ContentType::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', Page::STATUS_PUBLISHED)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function isPublished(): bool
    {
        return $this->status === Page::STATUS_PUBLISHED && (! $this->published_at || $this->published_at->isPast());
    }

    /** draft, review, scheduled or published, as for pages. */
    public function displayStatus(): string
    {
        return match (true) {
            $this->isPublished() => 'published',
            $this->status === Page::STATUS_PUBLISHED => 'scheduled',
            $this->status === Page::STATUS_REVIEW => 'review',
            default => 'draft',
        };
    }

    /**
     * "/events/spring-concert", or "/en/events/spring-concert" in another
     * language. Entries of types that are not translated live under every
     * language: by default the one being shown.
     */
    public function path(?string $code = null): string
    {
        $language = $this->shownIn($code);

        return $language->path('/'.$this->contentType->prefixFor($language->code).'/'.$this->slug);
    }

    /** The language an address is in: the entry's own, or for types that are not translated, the one asked for or shown. */
    private function shownIn(?string $code): Language
    {
        return $this->contentType->isTranslatable() ? $this->language() : (Languages::find($code) ?? Languages::current());
    }

    /** Keys of the fields that are the same in every language. @return list<string> */
    public function sharedKeys(): array
    {
        return array_values(array_map(fn (Field $f) => $f->key, array_filter($this->contentType?->fieldList(Languages::defaultCode()) ?? [], fn (Field $f) => $f->shared)));
    }

    /** Copy the shared fields to the translations. */
    public function syncSharedFields(): void
    {
        $keys = $this->sharedKeys();

        if ($keys === [] || ! $this->translation_group) {
            return;
        }

        $values = array_intersect_key((array) $this->fields, array_flip($keys));

        foreach ($this->translations() as $translation) {
            $fields = array_merge((array) $translation->fields, $values);

            if ($fields != (array) $translation->fields) {
                $translation->forceFill(['fields' => $fields])->saveQuietly();
            }
        }
    }

    /** The translation in the main language, which shared fields come from. */
    public function mainTranslation(): ?self
    {
        return $this->locale === Languages::defaultCode() ? null : $this->translation(Languages::defaultCode());
    }

    /** A draft of this entry in another language, to translate. Not saved. */
    public function newTranslation(string $code): self
    {
        $copy = $this->replicate(['published_at', 'translated_from_id', 'source_updated_at', 'source_snapshot']);
        $copy->fill($this->translationAttributes($code) + [
            'status' => Page::STATUS_DRAFT,
            'slug' => self::uniqueSlug($this->contentType, $this->slug, null, $code),
        ]);
        $copy->setRelation('contentType', $this->contentType);

        return $copy;
    }

    protected function translationQuery(): Builder
    {
        return static::query()->where('content_type_id', $this->content_type_id)->where('translation_group', $this->translation_group);
    }

    public function url(?string $code = null): string
    {
        $language = $this->shownIn($code);

        return $language->url('/'.$this->contentType->prefixFor($language->code).'/'.$this->slug);
    }

    /** A field's stored value. */
    public function field(string $key): mixed
    {
        return ((array) $this->getAttribute('fields'))[$key] ?? null;
    }

    /** A field's value formatted for visitors: escaped text, or HTML for Markdown, links and images. */
    public function display(string $key): HtmlString|string
    {
        return $this->contentType->field($key)?->display($this->field($key), $this->contentType) ?? '';
    }

    /**
     * The filled-in fields, in the type's order.
     *
     * @return list<array{field: Field, value: mixed, display: HtmlString|string}>
     */
    public function fieldList(): array
    {
        $list = [];

        foreach ($this->contentType->fieldList() as $field) {
            $value = $this->field($field->key);

            if (! $field->isEmpty($value)) {
                $list[] = ['field' => $field, 'value' => $value, 'display' => $field->display($value, $this->contentType)];
            }
        }

        return $list;
    }

    /**
     * The entries a relation field links to (published ones).
     *
     * @return Collection<int, Entry>
     */
    public function related(string $key): Collection
    {
        return $this->contentType->field($key)?->related($this->field($key)) ?? collect();
    }

    /**
     * Published entries of other types that link to this one, e.g. the events
     * at a place.
     *
     * @return Collection<int, Entry>
     */
    public function linkedFrom(?string $handle = null): Collection
    {
        $found = collect();
        $ids = array_map(fn (Entry $e) => $e->id, array_values($this->translationSet()));

        foreach (ContentType::cached() as $type) {
            if ($handle !== null && $type->handle !== $handle) {
                continue;
            }

            foreach ($type->fieldList() as $field) {
                if ($field->type !== 'entry' || $field->target !== $this->contentType->handle) {
                    continue;
                }

                // Links to any language of this one: a translation keeps its source's links.
                $query = $type->listed()->with('contentType');
                $query->where(function ($q) use ($field, $ids) {
                    foreach ($ids as $id) {
                        $field->multiple
                            ? $q->orWhereJsonContains('fields->'.$field->key, $id)
                            : $q->orWhere('fields->'.$field->key, $id);
                    }
                });
                $found = $found->merge($query->get());
            }
        }

        return $found->unique('id')->values();
    }

    /** The first image field's value, for lists and social media. */
    public function image(): ?string
    {
        foreach ($this->contentType->fieldList() as $field) {
            if ($field->type === 'image' && filled($this->field($field->key))) {
                return $this->field($field->key);
            }
        }

        return null;
    }

    /** @return array<string, mixed> Fields that are the same in every language are left out: they follow by themselves. */
    public function translatableContent(): array
    {
        $fields = (array) ($this->fields ?? []);

        foreach ($this->contentType?->fieldList() ?? [] as $field) {
            if ($field->shared) {
                unset($fields[$field->key]);
            }
        }
        ksort($fields);

        return [
            'title' => (string) $this->title,
            'meta_title' => $this->meta_title ?: null,
            'meta_description' => $this->meta_description ?: null,
            'fields' => $fields,
            'blocks' => array_values((array) ($this->blocks ?? [])),
        ];
    }

    /** The blocks as HTML. */
    public function html(): string
    {
        return app(Hooks::class)->apply('entry.html', app(BlockRenderer::class)->render($this->blocks), $this);
    }

    /** Plain text: the text fields, then the blocks. */
    public function plainText(): string
    {
        $parts = [];

        foreach ($this->contentType->fieldList() as $field) {
            if (in_array($field->type, ['textarea', 'markdown'], true)) {
                $parts[] = $field->text($this->field($field->key));
            }
        }

        $parts[] = app(BlockRenderer::class)->text($this->blocks);

        return trim(implode(' ', array_filter($parts)));
    }

    public function excerpt(int $length = 160): string
    {
        return Str::limit(preg_replace('/\s+/u', ' ', $this->plainText()), $length, '…', preserveWords: true);
    }

    /** @return list<array<string, mixed>> */
    public function blocksJsonLd(): array
    {
        return app(BlockRenderer::class)->jsonLd($this->blocks);
    }

    protected function getJsonCastFlags($key)
    {
        return parent::getJsonCastFlags($key) | (in_array($key, ['blocks', 'fields'], true) ? JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE : 0);
    }

    public static function uniqueSlug(ContentType $type, string $title, ?int $ignoreId = null, ?string $code = null): string
    {
        $code = Languages::codeOrDefault($code);
        $base = Str::slug($title) ?: 'entry';
        $slug = $base;
        $i = 2;

        while (in_array($slug, self::RESERVED_SLUGS, true)
            || static::query()->where('content_type_id', $type->id)->where('locale', $code)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
