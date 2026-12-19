<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Languages\Alternates;
use App\Languages\Language;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Page;
use App\Seo\SeoMeta;
use Illuminate\Http\Response;

/**
 * sitemap.xml and robots.txt, generated from the content.
 */
class SeoFilesController extends Controller
{
    /**
     * The languages this host serves: a language's own domain serves that
     * language, the main site the others. Each has its own sitemap.
     *
     * @return array<string, Language>
     */
    private static function languagesHere(): array
    {
        if ($own = Languages::forHost(request()->getHost())) {
            return [$own->code => $own];
        }

        return array_filter(Languages::published(), fn ($language) => $language->domain === null);
    }

    public function sitemap(): Response
    {
        $multilingual = Languages::isMultilingual();
        $items = [];

        foreach (SeoMeta::indexingDiscouraged() ? [] : self::languagesHere() as $language) {
            Languages::in($language, function () use (&$items) {
                array_push($items, ...$this->sitemapItems());
            });
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
            .($multilingual ? ' xmlns:xhtml="http://www.w3.org/1999/xhtml"' : '').'>'."\n";

        foreach ($items as $item) {
            $xml .= "  <url>\n    <loc>".e($item['loc'])."</loc>\n";

            if ($item['lastmod'] ?? null) {
                $xml .= '    <lastmod>'.$item['lastmod']."</lastmod>\n";
            }

            // Every language of the address, for search engines in other countries.
            foreach ((new SeoMeta(''))->withAlternates($item['alternates'] ?? [], $item['x_default'] ?? null)->hreflangs() as $link) {
                $xml .= '    <xhtml:link rel="alternate" hreflang="'.e($link['hreflang']).'" href="'.e($link['url']).'"/>'."\n";
            }

            $xml .= "  </url>\n";
        }

        $xml .= "</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * The addresses in the language being shown: pages, archives, category
     * and tag pages, and entries.
     *
     * @return list<array{loc: string, lastmod?: string, alternates?: array<string, string>}>
     */
    private function sitemapItems(): array
    {
        $items = [];

        $pages = Page::query()->published()->inLanguage()->where('noindex', false)
            ->orderByDesc('is_home')->orderBy('slug')->get()
            // A page whose canonical URL points elsewhere does not belong in the sitemap.
            ->filter(fn (Page $page) => ! $page->canonical_url || $page->canonical_url === $page->url());

        foreach ($pages as $page) {
            $items[] = [
                'loc' => $page->url(),
                'lastmod' => $page->updated_at->toAtomString(),
                'alternates' => $page->is_home ? Alternates::forHome() : Alternates::forContent($page),
                'x_default' => $page->is_home ? SeoMeta::homeXDefault() : null,
            ];
        }

        // Content types: their archives and entries.
        foreach (ContentType::cached() as $type) {
            $entries = $type->entries()->published()->inLanguage()->where('noindex', false)->orderBy('slug')->get();

            if ($type->hasArchive()) {
                $pages = max(1, (int) ceil($type->listed()->count() / $type->perPage()));
                for ($page = 1; $page <= $pages; $page++) {
                    $items[] = ['loc' => $type->url($page), 'alternates' => $page === 1 ? Alternates::forArchive($type) : []];
                }
            }

            // Category and tag pages.
            foreach ($type->fieldList() as $field) {
                foreach (array_keys($type->terms($field)) as $slug) {
                    $items[] = ['loc' => url($type->termPath($field, $slug))];
                }
            }

            foreach ($entries as $entry) {
                $entry->setRelation('contentType', $type);

                if ($entry->canonical_url && $entry->canonical_url !== $entry->url()) {
                    continue;
                }

                $items[] = [
                    'loc' => $entry->url(),
                    'lastmod' => $entry->updated_at->toAtomString(),
                    'alternates' => Alternates::forContent($entry),
                ];
            }
        }

        return $items;
    }

    public function robots(): Response
    {
        $lines = ['User-agent: *'];

        if (SeoMeta::indexingDiscouraged()) {
            $lines[] = 'Disallow: /';
        } else {
            $lines[] = 'Disallow: /admin';
            $lines[] = 'Disallow: /install';
            $lines[] = '';
            $lines[] = 'Sitemap: '.url('sitemap.xml');
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
