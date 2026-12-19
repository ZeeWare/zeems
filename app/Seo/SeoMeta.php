<?php

namespace App\Seo;

use App\Models\Page;
use App\Models\Setting;

/**
 * Everything that goes into a page's <head> for search engines and social
 * networks: title, description, canonical URL, robots, Open Graph and JSON-LD.
 */
final class SeoMeta
{
    /** The previous and next page of a list, for rel="prev" and rel="next". */
    public ?string $prev = null;

    public ?string $next = null;

    /** @var list<array{title: string, url: string}> RSS feeds, for <link rel="alternate">. */
    public array $feeds = [];

    /**
     * @param  list<array<string, mixed>>  $jsonLd
     */
    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $canonical = null,
        public bool $noindex = false,
        public string $type = 'website',
        public ?string $image = null,
        public array $jsonLd = [],
    ) {
        $this->image ??= Setting::get('seo.default_og_image') ?: null;

        if (self::indexingDiscouraged()) {
            $this->noindex = true;
        }
    }

    public static function forPage(Page $page): self
    {
        $site = self::siteName();
        $description = $page->meta_description ?: $page->excerpt();
        $url = $page->url();

        if ($page->meta_title) {
            $title = $page->meta_title;
        } elseif ($page->is_home) {
            $tagline = Setting::get('site.tagline');
            $title = $tagline ? "$site – $tagline" : $site;
        } else {
            $title = "{$page->title} – $site";
        }

        $jsonLd = [];

        if ($page->is_home) {
            $jsonLd[] = self::website();
        } else {
            $jsonLd[] = array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'name' => $page->title,
                'description' => $description ?: null,
                'url' => $url,
                'inLanguage' => app()->getLocale(),
                'datePublished' => $page->published_at?->toIso8601String(),
                'dateModified' => $page->updated_at?->toIso8601String(),
                'isPartOf' => ['@type' => 'WebSite', 'name' => $site, 'url' => url('/')],
            ]);
            $jsonLd[] = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => $site, 'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $page->title, 'item' => $url],
                ],
            ];
        }

        array_push($jsonLd, ...$page->blocksJsonLd());

        return new self(
            title: $title,
            description: $description ?: null,
            canonical: $page->canonical_url ?: $url,
            noindex: $page->noindex || ! $page->isPublished(),
            type: $page->is_home ? 'website' : 'article',
            image: $page->og_image ?: null,
            jsonLd: $jsonLd,
        );
    }

    /** For a home page that has no page behind it yet. */
    public static function forHome(): self
    {
        $site = self::siteName();
        $tagline = Setting::get('site.tagline');

        return new self(
            title: $tagline ? "$site – $tagline" : $site,
            description: $tagline ?: null,
            canonical: url('/'),
            jsonLd: [self::website()],
        );
    }

    public static function notFound(): self
    {
        return new self(title: __('front.not_found.title').' – '.self::siteName(), noindex: true);
    }

    public static function siteName(): string
    {
        return (string) Setting::get('site.name', config('app.name'));
    }

    public static function indexingDiscouraged(): bool
    {
        return (bool) Setting::get('seo.discourage_indexing', false);
    }

    /** og:locale wants "sv_SE", not "sv". */
    public function ogLocale(): string
    {
        return match (app()->getLocale()) {
            'sv' => 'sv_SE',
            'en' => 'en_US',
            default => app()->getLocale(),
        };
    }

    /**
     * JSON for a <script type="application/ld+json"> block, safe to print raw.
     */
    public function jsonLdScript(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    private static function website(): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => self::siteName(),
            'description' => Setting::get('site.tagline') ?: null,
            'url' => url('/'),
            'inLanguage' => app()->getLocale(),
        ]);
    }
}
