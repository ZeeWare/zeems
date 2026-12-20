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
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the public site with the active theme.
 */
class PageController extends Controller
{
    public function __construct(private readonly ThemeManager $themes) {}

    public function home(Request $request): Response
    {
        // A language's own domain: its home page.
        if ($language = Languages::forHost($request->getHost())) {
            return $this->homeIn(Languages::use($language), $request);
        }

        // Every language under its prefix: "/" sends visitors to theirs.
        if (Languages::prefixesEverywhere()) {
            return $this->chooseLanguage($request);
        }

        return $this->homeIn(Languages::use(Languages::default()), $request);
    }

    /**
     * "/" when every language has a prefix: a redirect to the visitor's
     * language (from the browser's Accept-Language), or in static builds,
     * where nothing runs, a page to choose one.
     */
    private function chooseLanguage(Request $request): Response
    {
        $this->themes->activate();
        $languages = Languages::visible();
        Languages::use(Languages::default());

        if (Viewer::isStaticBuild()) {
            $view = View::exists('theme::language-choice') ? 'theme::language-choice' : 'content.language-choice';

            return response()->view($view, ['languages' => $languages, 'seo' => SeoMeta::forLanguageChoice()]);
        }

        $wanted = array_map(fn ($l) => strtolower(str_replace('_', '-', $l)), $request->getLanguages());
        $choice = Languages::default();

        foreach ($wanted as $code) {
            $match = collect($languages)->first(fn ($l) => $l->code === $code || strtolower((string) $l->region) === $code)
                ?? collect($languages)->first(fn ($l) => $l->code === explode('-', $code)[0]);

            if ($match) {
                $choice = $match;

                break;
            }
        }

        return redirect($choice->path('/'), 302)->header('Vary', 'Accept-Language');
    }

    public function show(Request $request, string $path): Response
    {
        $this->themes->activate();

        // On a language's own domain everything is in that language. Elsewhere
        // "/en/about" is "about" in English, and paths without a prefix are in the main language.
        [$language, $slug] = ($own = Languages::forHost($request->getHost()))
            ? [$own, trim($path, '/')]
            : Languages::split($path);
        Languages::use($language);

        // Every language has a prefix, and this path has none: not a page, but perhaps an old address.
        $unprefixed = ! $own && $language->hasPrefix && $slug === trim($path, '/');

        if ($slug === '' && $language->hasPrefix) {
            // One address per home page: "/en", not "/EN" or "/en/".
            if (trim($path, '/') !== $language->prefix) {
                return redirect($language->path('/'), 301);
            }

            return $this->homeIn($language, $request);
        }

        $page = $unprefixed ? null : $this->pages($request)->where('slug', strtolower($slug))->first();

        if ($page) {
            // One URL per page: "/" for the home page, lower case for the rest.
            if ($page->is_home || '/'.trim($path, '/') !== $page->path()) {
                return redirect($page->path(), 301);
            }

            return response()->view('theme::page', ['page' => $page, 'seo' => SeoMeta::forPage($page)]);
        }

        // Entries and archives of content types.
        if (! $unprefixed && $response = app(EntryController::class)->resolve($request, $slug, $path)) {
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
