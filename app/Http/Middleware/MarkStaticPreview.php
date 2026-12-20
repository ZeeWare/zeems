<?php

namespace App\Http\Middleware;

use App\Static\StaticSite;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In static mode the built files are the real site, and pages served by
 * Laravel are only a preview. Keep search engines away from the preview, so
 * they do not index the same content twice.
 */
class MarkStaticPreview
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (StaticSite::enabled()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
