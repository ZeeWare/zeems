<?php

namespace App\Models;

use App\Media\ResponsiveImages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Page extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    /** Paths a page may not use, because ZeeMS routes them itself. */
    public const RESERVED_SLUGS = [
        'admin', 'install', 'up', 'sitemap.xml', 'robots.txt', 'zeems', 'themes', 'storage', 'build',
    ];

    protected $fillable = [
        'title', 'slug', 'content', 'status', 'is_home', 'published_at',
        'meta_title', 'meta_description', 'canonical_url', 'noindex', 'og_image', 'author_id',
    ];

    protected function casts(): array
    {
        return [
            'is_home' => 'boolean',
            'noindex' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Page $page) {
            if ($page->status === self::STATUS_PUBLISHED && ! $page->published_at) {
                $page->published_at = now();
            }
        });

        // Only one home page.
        static::saved(function (Page $page) {
            if ($page->is_home) {
                static::query()->whereKeyNot($page->getKey())->where('is_home', true)->update(['is_home' => false]);
            }
        });

        // Keep old links working: changing a slug adds a 301 from the old path.
        static::updated(function (Page $page) {
            if ($page->wasChanged('slug') && $page->getOriginal('slug')) {
                Redirect::remember('/'.$page->getOriginal('slug'), '/'.$page->slug);
            }
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::STATUS_PUBLISHED)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && (! $this->published_at || $this->published_at->isPast());
    }

    /** The page's path on the site: "/" for the home page. */
    public function path(): string
    {
        return $this->is_home ? '/' : '/'.$this->slug;
    }

    public function url(): string
    {
        return url($this->path());
    }

    /**
     * The content as HTML. Content is written in Markdown by signed-in staff,
     * so raw HTML (embeds, for example) is allowed; unsafe links are not.
     */
    public function html(): string
    {
        $html = Str::markdown((string) $this->content, [
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
        ]);

        return app(ResponsiveImages::class)->enhance($html);
    }

    /** Plain-text excerpt, used when no meta description is set. */
    public function excerpt(int $length = 160): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($this->html())));

        return Str::limit($text, $length, '…', preserveWords: true);
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'page';
        $slug = $base;
        $i = 2;

        while (in_array($slug, self::RESERVED_SLUGS, true)
            || static::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
