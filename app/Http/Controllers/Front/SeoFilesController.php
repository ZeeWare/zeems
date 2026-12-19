<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Seo\SeoMeta;
use Illuminate\Http\Response;

/**
 * sitemap.xml and robots.txt, generated from the content.
 */
class SeoFilesController extends Controller
{
    public function sitemap(): Response
    {
        $pages = SeoMeta::indexingDiscouraged()
            ? collect()
            : Page::query()->published()->where('noindex', false)
                ->orderByDesc('is_home')->orderBy('slug')->get()
                // A page whose canonical URL points elsewhere does not belong in the sitemap.
                ->filter(fn (Page $page) => ! $page->canonical_url || $page->canonical_url === $page->url());

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($pages as $page) {
            $xml .= "  <url>\n"
                .'    <loc>'.e($page->url())."</loc>\n"
                .'    <lastmod>'.$page->updated_at->toAtomString()."</lastmod>\n"
                ."  </url>\n";
        }

        $xml .= "</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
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
