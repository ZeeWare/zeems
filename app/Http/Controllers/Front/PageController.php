<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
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

    public function show(Request $request, string $path): Response
    {
        $this->themes->activate();

        $slug = trim($path, '/');
        $page = $this->pages($request)->where('slug', strtolower($slug))->first();

        if ($page) {
            // One URL per page: "/" for the home page, lower case for the rest.
            if ($page->is_home || $slug !== $page->slug) {
                return redirect($page->path(), 301);
            }

            return response()->view('theme::page', ['page' => $page, 'seo' => SeoMeta::forPage($page)]);
        }

        // Entries and archives of content types.
        if ($response = app(EntryController::class)->resolve($request, $slug)) {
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

    /** Published pages, plus drafts for signed-in staff, who can preview them. */
    private function pages(Request $request)
    {
        return Page::query()->when(! Viewer::isStaff(), fn ($q) => $q->published());
    }
}
