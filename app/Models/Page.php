<?php

namespace App\Models;

use App\Blocks\BlockRenderer;
use App\Plugins\Hooks;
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

    /** Written by an author and waiting for an editor to publish it. */
    public const STATUS_REVIEW = 'review';

    /** Paths a page may not use, because ZeeMS routes them itself. */
    public const RESERVED_SLUGS = [
        'admin', 'install', 'up', 'mcp', 'sitemap.xml', 'robots.txt', 'zeems', 'themes', 'plugins', 'storage', 'build',
    ];

    protected $fillable = [
        'title', 'slug', 'blocks', 'status', 'is_home', 'published_at',
        'meta_title', 'meta_description', 'canonical_url', 'noindex', 'og_image', 'author_id',
    ];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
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

    /**
     * What the admin shows: draft, review, scheduled or published.
     */
    public function displayStatus(): string
    {
        return match (true) {
            $this->isPublished() => 'published',
            $this->status === self::STATUS_PUBLISHED => 'scheduled',
            $this->status === self::STATUS_REVIEW => 'review',
            default => 'draft',
        };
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

    /** The content as HTML, rendered block by block. */
    public function html(): string
    {
        return app(Hooks::class)->apply('page.html', app(BlockRenderer::class)->render($this->blocks), $this);
    }

    /** The content as plain text. */
    public function plainText(): string
    {
        return app(BlockRenderer::class)->text($this->blocks);
    }

    /** Plain-text excerpt, used when no meta description is set. */
    public function excerpt(int $length = 160): string
    {
        return Str::limit($this->plainText(), $length, '…', preserveWords: true);
    }

    /**
     * Structured data from the page's blocks, such as a FAQPage.
     *
     * @return list<array<string, mixed>>
     */
    public function blocksJsonLd(): array
    {
        return app(BlockRenderer::class)->jsonLd($this->blocks);
    }

    /**
     * Blocks are stored with readable slashes and characters, so the media
     * library can find the pages that use a file.
     */
    protected function getJsonCastFlags($key)
    {
        return parent::getJsonCastFlags($key) | ($key === 'blocks' ? JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE : 0);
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
