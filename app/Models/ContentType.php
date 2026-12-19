<?php

namespace App\Models;

use App\Content\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * A kind of content besides pages, such as events or products: its name,
 * the address its entries live under, and its fields. See
 * docs/INNEHALLSTYPER.md.
 *
 * Settings: blocks (entries have a block editor), per_page (on the
 * archive), sort_by ("published_at", "title" or a field key),
 * sort_direction, hide_past (with a date field: only entries from today on),
 * archive (show the archive page), schema_type (schema.org).
 */
class ContentType extends Model
{
    public const SCHEMA_TYPES = ['Article', 'BlogPosting', 'NewsArticle', 'Event', 'Product', 'Person', 'CreativeWork'];

    public const DEFAULTS = [
        'blocks' => true,
        'per_page' => 12,
        'sort_by' => 'published_at',
        'sort_direction' => 'desc',
        'hide_past' => false,
        'archive' => true,
        'schema_type' => null,
        'feed' => false,
    ];

    protected $fillable = ['handle', 'name', 'name_plural', 'prefix', 'fields', 'settings', 'source'];

    /** @var array<string, self>|null All types, once per request. */
    private static ?array $all = null;

    protected function casts(): array
    {
        return ['fields' => 'array', 'settings' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$all = null);
        static::deleted(fn () => self::$all = null);

        // Keep old links working when the prefix changes.
        static::updated(function (ContentType $type) {
            if ($type->wasChanged('prefix') && $type->getOriginal('prefix')) {
                Redirect::remember('/'.$type->getOriginal('prefix'), '/'.$type->prefix);

                foreach ($type->entries()->pluck('slug') as $slug) {
                    Redirect::remember('/'.$type->getOriginal('prefix').'/'.$slug, '/'.$type->prefix.'/'.$slug);
                }
            }
        });
    }

    /**
     * Every type, by prefix. Cached for the request; empty before the
     * tables exist.
     *
     * @return array<string, self>
     */
    public static function cached(): array
    {
        if (self::$all === null) {
            try {
                self::$all = static::query()->orderBy('name_plural')->get()->keyBy('prefix')->all();
            } catch (Throwable) {
                return [];
            }
        }

        return self::$all;
    }

    public static function flushCache(): void
    {
        self::$all = null;
    }

    public static function forPrefix(string $prefix): ?self
    {
        return self::cached()[strtolower($prefix)] ?? null;
    }

    /** Prefixes in use, which pages may not take as their address. @return list<string> */
    public static function prefixes(): array
    {
        return array_keys(self::cached());
    }

    /**
     * Defined by a plugin or theme: its fields and settings come from there.
     * After "make it our own" the source is kept as "own:<source>".
     */
    public function isLocked(): bool
    {
        return $this->source !== null && ! str_starts_with($this->source, 'own:');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /** @return list<Field> */
    public function fieldList(): array
    {
        return array_map(fn ($field) => Field::fromArray((array) $field), array_values((array) $this->getAttribute('fields')));
    }

    public function field(string $key): ?Field
    {
        foreach ($this->fieldList() as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    public function setting(string $key): mixed
    {
        return ((array) $this->settings)[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public function hasBlocks(): bool
    {
        return (bool) $this->setting('blocks');
    }

    public function hasArchive(): bool
    {
        return (bool) $this->setting('archive');
    }

    /** An RSS feed at /<prefix>/feed.xml. */
    public function hasFeed(): bool
    {
        return (bool) $this->setting('feed');
    }

    public function perPage(): int
    {
        return max(1, min(100, (int) $this->setting('per_page')));
    }

    public function path(int $page = 1): string
    {
        return '/'.$this->prefix.($page > 1 ? '/page/'.$page : '');
    }

    public function url(int $page = 1): string
    {
        return url($this->path($page));
    }

    /**
     * The values in use for a term field, as labels: a select's options, or
     * every tag any entry has.
     *
     * @return list<string>
     */
    public function usedTerms(Field $field, bool $publishedOnly = false): array
    {
        if ($field->type === 'select') {
            return array_values($field->options);
        }

        $tags = [];
        $query = $publishedOnly ? $this->entries()->published() : $this->entries();

        foreach ($query->pluck('fields') as $fields) {
            foreach ((array) (((array) $fields)[$field->key] ?? []) as $tag) {
                $tags[mb_strtolower((string) $tag)] ??= (string) $tag;
            }
        }

        natcasesort($tags);

        return array_values($tags);
    }

    /**
     * The term pages of a field: [slug => label] for every value with
     * published entries.
     *
     * @return array<string, string>
     */
    public function terms(Field $field): array
    {
        if (! $field->hasTerms()) {
            return [];
        }

        $terms = [];

        if ($field->type === 'select') {
            foreach ($field->options as $value => $label) {
                if ((clone $this->listed())->where('fields->'.$field->key, (string) $value)->exists()) {
                    $terms[Field::termSlug((string) $value)] = $label;
                }
            }

            return $terms;
        }

        foreach ($this->usedTerms($field, publishedOnly: true) as $tag) {
            $terms[Field::termSlug($tag)] ??= $tag;
        }

        return $terms;
    }

    /**
     * The listed entries with one term, and its label, or null when nothing has it.
     *
     * @return array{label: string, query: HasMany}|null
     */
    public function termQuery(Field $field, string $slug): ?array
    {
        if ($field->type === 'select') {
            foreach ($field->options as $value => $label) {
                if (Field::termSlug((string) $value) === $slug) {
                    return ['label' => $label, 'query' => $this->listed()->where('fields->'.$field->key, (string) $value)];
                }
            }

            return null;
        }

        foreach ($this->usedTerms($field, publishedOnly: true) as $tag) {
            if (Field::termSlug($tag) === $slug) {
                // Tags are matched as written; case variants were merged above.
                return ['label' => $tag, 'query' => $this->listed()->whereJsonContains('fields->'.$field->key, $tag)];
            }
        }

        return null;
    }

    /** The field whose values have archives at this address segment. */
    public function termField(string $segment): ?Field
    {
        foreach ($this->fieldList() as $field) {
            if ($field->segment === $segment) {
                return $field;
            }
        }

        return null;
    }

    public function termPath(Field $field, string $slug, int $page = 1): string
    {
        return $this->path().'/'.$field->segment.'/'.$slug.($page > 1 ? '/page/'.$page : '');
    }

    /**
     * Published entries in the type's order, without past ones when the
     * type hides them.
     */
    public function listed()
    {
        $query = $this->entries()->published();
        $sort = (string) $this->setting('sort_by');
        $direction = $this->setting('sort_direction') === 'asc' ? 'asc' : 'desc';
        $field = $this->field($sort);

        if ($field) {
            if ($this->setting('hide_past') && in_array($field->type, ['date', 'datetime'], true)) {
                $query->where('fields->'.$field->key, '>=', today()->format('Y-m-d'));
            }

            $query->orderBy('fields->'.$field->key, $direction);
        } else {
            $query->orderBy(in_array($sort, ['title', 'published_at'], true) ? $sort : 'published_at', $direction);
        }

        return $query->orderBy('id', $direction);
    }
}
