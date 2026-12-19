<?php

namespace App\Models;

use App\Content\Field;
use App\Languages\Languages;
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
        // false: "the same in all languages", entries are not translated.
        'translatable' => true,
    ];

    protected $fillable = ['handle', 'name', 'name_plural', 'prefix', 'fields', 'settings', 'languages', 'source'];

    /** @var array<string, self>|null All types, once per request. */
    private static ?array $all = null;

    protected function casts(): array
    {
        return ['fields' => 'array', 'settings' => 'array', 'languages' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$all = null);
        static::deleted(fn () => self::$all = null);

        // Keep old links working when an address changes, in every language.
        static::updating(function (ContentType $type) {
            if ($type->isDirty('prefix') || $type->isDirty('languages')) {
                $type->oldPaths = $type->getOriginalPaths();
            }
        });

        static::updated(function (ContentType $type) {
            foreach ($type->oldPaths ?? [] as $code => $old) {
                $language = Languages::find($code);
                $prefix = $type->prefixFor($code);

                if ($language === null || $old['prefix'] === $prefix) {
                    continue;
                }

                Redirect::remember($language->path('/'.$old['prefix']), $language->path('/'.$prefix));

                foreach ($type->entries()->where('locale', $code)->pluck('slug') as $slug) {
                    Redirect::remember($language->path('/'.$old['prefix'].'/'.$slug), $language->path('/'.$prefix.'/'.$slug));
                }
            }

            $type->oldPaths = null;
        });
    }

    /** @var array<string, array{prefix: string}>|null The prefixes before a change, while it is saved. */
    private ?array $oldPaths = null;

    /** @return array<string, array{prefix: string}> */
    private function getOriginalPaths(): array
    {
        $original = new self;
        $original->setRawAttributes($this->getRawOriginal());
        $paths = [];

        foreach (Languages::all() as $code => $language) {
            $paths[$code] = ['prefix' => $original->prefixFor($code)];
        }

        return $paths;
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

    /** The type at a prefix in a language (by default the one being shown). */
    public static function forPrefix(string $prefix, ?string $code = null): ?self
    {
        $prefix = strtolower($prefix);
        $code ??= Languages::currentCode();

        foreach (self::cached() as $type) {
            if ($type->prefixFor($code) === $prefix) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Prefixes in use in a language (by default the main one), which pages
     * may not take as their address.
     *
     * @return list<string>
     */
    public static function prefixes(?string $code = null): array
    {
        $code ??= Languages::defaultCode();

        return array_values(array_map(fn (self $type) => $type->prefixFor($code), self::cached()));
    }

    /**
     * The type's address in a language: its own for that language, if it
     * has one, else the main one ("events" and "evenemang").
     */
    public function prefixFor(string $code): string
    {
        $own = ((array) ($this->getAttribute('languages') ?? []))[$code]['prefix'] ?? null;

        return is_string($own) && $own !== '' && $code !== Languages::defaultCode() ? $own : (string) $this->prefix;
    }

    /** A name in a language ("name" or "name_plural"), or the main one. */
    public function nameFor(string $key, ?string $code = null): string
    {
        $code ??= Languages::currentCode();
        $own = $code !== Languages::defaultCode() ? (((array) ($this->getAttribute('languages') ?? []))[$code][$key] ?? null) : null;

        return is_string($own) && $own !== '' ? $own : (string) $this->getAttributeFromArray($key);
    }

    /** On the site, in the language being shown: "Events" on /en/events. */
    protected function getNameAttribute(?string $value): ?string
    {
        return $this->exists && $value !== null ? $this->nameFor('name') : $value;
    }

    protected function getNamePluralAttribute(?string $value): ?string
    {
        return $this->exists && $value !== null ? $this->nameFor('name_plural') : $value;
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

    /**
     * The fields, in a language (by default the one being shown): on
     * /en/news a field has its English label, address segment and choices.
     *
     * @return list<Field>
     */
    public function fieldList(?string $code = null): array
    {
        $code ??= Languages::currentCode();
        $own = $code !== Languages::defaultCode() ? (array) (((array) ($this->getAttribute('languages') ?? []))[$code]['fields'] ?? []) : [];

        return array_map(function ($data) use ($own) {
            $field = Field::fromArray((array) $data);

            return is_array($own[$field->key] ?? null) ? $field->translated($own[$field->key]) : $field;
        }, array_values((array) $this->getAttribute('fields')));
    }

    public function field(string $key, ?string $code = null): ?Field
    {
        foreach ($this->fieldList($code) as $field) {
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

    /**
     * Entries are translated, one per language. When not, every entry is
     * written once, in the main language, and shown under every language's
     * address with its canonical URL in the main language (a team, say).
     */
    public function isTranslatable(): bool
    {
        return (bool) $this->setting('translatable');
    }

    /** The language the entries shown in a language are in: that one, or the main one for types that are not translated. */
    public function contentLocale(?string $code = null): string
    {
        return $this->isTranslatable() ? ($code ?? Languages::currentCode()) : Languages::defaultCode();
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

    /** The archive's path, in a language (by default the one being shown). */
    public function path(int $page = 1, ?string $code = null): string
    {
        $language = Languages::find($code) ?? Languages::current();

        return $language->path('/'.$this->prefixFor($language->code).($page > 1 ? '/page/'.$page : ''));
    }

    public function url(int $page = 1, ?string $code = null): string
    {
        $language = Languages::find($code) ?? Languages::current();

        return $language->url('/'.$this->prefixFor($language->code).($page > 1 ? '/page/'.$page : ''));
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
        $query = $publishedOnly ? $this->entries()->published()->inLanguage($this->contentLocale()) : $this->entries();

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
     * type hides them, in a language (by default the one being shown).
     */
    public function listed(?string $code = null)
    {
        $query = $this->entries()->published()->inLanguage($this->contentLocale($code));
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
