<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uses the language picked on the installer's first step, or the browser's.
 */
class SetInstallerLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config('zeems.locales'));
        $locale = $request->session()->get('install.locale')
            ?? $request->getPreferredLanguage($locales)
            ?? config('app.locale');

        app()->setLocale(in_array($locale, $locales, true) ? $locale : 'en');

        return $next($request);
    }
}
