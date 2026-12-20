<?php

namespace App\Seo;

use App\Languages\Alternates;
use App\Languages\Languages;
use App\Models\Page;
use App\Models\Setting;
use App\Theme\ThemeSettings;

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

    /** @var array<string, string> The page in every language, by code, for hreflang and the language switcher. */
    public array $alternates = [];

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
            $tagline = self::tagline();
            $title = $tagline ? "$site – $tagline" : $site;
        } else {
            $title = "{$page->title} – $site";
        }

        $jsonLd = [];

        if ($page->is_home) {
            array_push($jsonLd, ...self::homeJsonLd());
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
                'isPartOf' => ['@type' => 'WebSite', 'name' => $site, 'url' => self::home()],
            ]);
            $jsonLd[] = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => $site, 'item' => self::home()],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $page->title, 'item' => $url],
                ],
            ];
        }

        array_push($jsonLd, ...$page->blocksJsonLd());

        return (new self(
            title: $title,
            description: $description ?: null,
            canonical: $page->canonical_url ?: $url,
            noindex: $page->noindex || ! $page->isPublished(),
            type: $page->is_home ? 'website' : 'article',
            image: $page->og_image ?: null,
            jsonLd: $jsonLd,
        ))->withAlternates(...$page->is_home ? [Alternates::forHome(), self::homeXDefault()] : [Alternates::forContent($page)]);
    }

    /** For a home page that has no page behind it yet. */
    public static function forHome(): self
    {
        $site = self::siteName();
        $tagline = self::tagline();

        return (new self(
            title: $tagline ? "$site – $tagline" : $site,
            description: $tagline ?: null,
            canonical: self::home(),
            jsonLd: self::homeJsonLd(),
        ))->withAlternates(Alternates::forHome(), self::homeXDefault());
    }

    public static function notFound(): self
    {
        return new self(title: __('front.not_found.title').' – '.self::siteName(), noindex: true);
    }

    /** The site's name, in the language being shown. */
    public static function siteName(): string
    {
        return (string) Languages::setting('site.name', config('app.name'));
    }

    /** The site's tagline, in the language being shown. */
    public static function tagline(): ?string
    {
        return Languages::setting('site.tagline') ?: null;
    }

    /** The home page of the language being shown: "/" or "/en". */
    public static function home(): string
    {
        return Languages::current()->url('/');
    }

    /** The address for x-default: the main language's, or "/" for the home pages when it lets visitors choose. */
    public ?string $xDefault = null;

    /** @param  array<string, string>  $alternates */
    public function withAlternates(array $alternates, ?string $xDefault = null): self
    {
        // A page only in one language has nothing to point to.
        $this->alternates = count($alternates) > 1 ? $alternates : [];
        $this->xDefault = $xDefault;

        return $this;
    }

    /** "/" when every language has a prefix: the choice of language. */
    public static function forLanguageChoice(): self
    {
        $site = self::siteName();

        return (new self(title: $site, canonical: url('/'), jsonLd: [self::website()]))
            ->withAlternates(Alternates::forHome(), url('/'));
    }

    /** x-default for the home pages: "/" when it lets visitors choose their language. */
    public static function homeXDefault(): ?string
    {
        return Languages::prefixesEverywhere() ? url('/') : null;
    }

    /**
     * hreflang links: every language of the page, and x-default for the main
     * language's.
     *
     * @return list<array{hreflang: string, url: string}>
     */
    public function hreflangs(): array
    {
        $links = [];

        foreach ($this->alternates as $code => $url) {
            if ($language = Languages::find($code)) {
                $links[] = ['hreflang' => $language->hreflang(), 'url' => $url];
            }
        }

        if ($links !== [] && ($default = $this->xDefault ?? $this->alternates[Languages::defaultCode()] ?? null)) {
            $links[] = ['hreflang' => 'x-default', 'url' => $default];
        }

        return $links;
    }

    /** og:locale:alternate: the other languages the page is in. @return list<string> */
    public function ogLocaleAlternates(): array
    {
        $current = Languages::currentCode();

        return array_values(array_filter(array_map(
            fn ($code) => $code === $current ? null : Languages::find($code)?->ogLocale(),
            array_keys($this->alternates),
        )));
    }

    public static function indexingDiscouraged(): bool
    {
        return (bool) Setting::get('seo.discourage_indexing', false);
    }

    /** og:locale wants "sv_SE", not "sv". */
    public function ogLocale(): string
    {
        return Languages::current()->ogLocale();
    }

    /**
     * JSON for a <script type="application/ld+json"> block, safe to print raw.
     */
    public function jsonLdScript(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** The home page's structured data: the website, and the organization when the site has a logo. */
    private static function homeJsonLd(): array
    {
        $logo = app(ThemeSettings::class)->logo();

        return array_values(array_filter([
            self::website(),
            $logo ? [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => self::siteName(),
                'url' => self::home(),
                'logo' => $logo['url'],
            ] : null,
        ]));
    }

    private static function website(): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => self::siteName(),
            'description' => self::tagline() ?: null,
            'url' => self::home(),
            'inLanguage' => app()->getLocale(),
        ]);
    }
}
