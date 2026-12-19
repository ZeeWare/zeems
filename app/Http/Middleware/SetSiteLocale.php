<?php

namespace App\Http\Middleware;

use App\Languages\Languages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public site starts in its main language. PageController switches to
 * another one when the path starts with its prefix ("/en/…").
 */
class SetSiteLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        Languages::use(Languages::default());

        return $next($request);
    }
}
