<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Languages\Language;
use App\Languages\Languages;
use App\Models\Page;
use App\Models\Redirect;
use App\Plugins\Hooks;
use App\Seo\SeoMeta;
use App\Support\Viewer;
use App\Theme\ThemeManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the public site with the active theme.
 */
class PageController extends Controller
{
    public function __construct(private readonly ThemeManager $themes) {}

    public function home(Request $request): Response
    {
        return $this->homeIn(Languages::use(Languages::default()), $request);
    }

    public function show(Request $request, string $path): Response
    {
        $this->themes->activate();

        // "/en/about" is "about" in English; paths without a prefix are in the main language.
        [$language, $slug] = Languages::split($path);
        Languages::use($language);

        if ($slug === '' && ! $language->isDefault) {
            // One address per home page: "/en", not "/EN" or "/en/".
            if (trim($path, '/') !== $language->prefix) {
                return redirect($language->path('/'), 301);
            }

            return $this->homeIn($language, $request);
        }

        $page = $this->pages($request)->where('slug', strtolower($slug))->first();

        if ($page) {
            // One URL per page: "/" for the home page, lower case for the rest.
            if ($page->is_home || '/'.trim($path, '/') !== $page->path()) {
                return redirect($page->path(), 301);
            }

            return response()->view('theme::page', ['page' => $page, 'seo' => SeoMeta::forPage($page)]);
        }

        // Entries and archives of content types.
        if ($response = app(EntryController::class)->resolve($request, $slug, $path)) {
            return $response;
        }

        if ($redirect = Redirect::findFor($path)) {
            $redirect->recordHit();

            return redirect($redirect->to_path, $redirect->status_code);
        }

        if (! Viewer::isStaticBuild()) {
            app(Hooks::class)->fire('front.not_found', $request);
        }

        return response()->view('theme::404', ['seo' => SeoMeta::notFound()], 404);
    }

    /** A language's home page, or the theme's home template while it has none. */
    private function homeIn(Language $language, Request $request): Response
    {
        $this->themes->activate();

        $page = $this->pages($request)->where('is_home', true)->first();

        if (! $page) {
            return response()->view('theme::home', [
                'page' => null,
                'seo' => SeoMeta::forHome(),
            ]);
        }

        return response()->view('theme::home', ['page' => $page, 'seo' => SeoMeta::forPage($page)]);
    }

    /** Published pages in the language being shown, plus drafts for signed-in staff, who can preview them. */
    private function pages(Request $request)
    {
        return Page::query()->inLanguage()->when(! Viewer::isStaff(), fn ($q) => $q->published());
    }
}
