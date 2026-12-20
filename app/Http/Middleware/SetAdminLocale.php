<?php

namespace App\Http\Middleware;

use App\Languages\Languages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin is in the signed-in user's own language (chosen under My
 * account), else in the site's main language, if ZeeMS is translated into
 * it, else in English.
 */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = config('zeems.locales');

        foreach ([$request->user()?->locale, Languages::defaultCode()] as $locale) {
            if (is_string($locale) && array_key_exists($locale, $locales)) {
                app()->setLocale($locale);

                break;
            }
        }

        return $next($request);
    }
}
