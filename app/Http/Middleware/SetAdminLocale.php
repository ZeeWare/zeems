<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the admin in the language chosen for the site.
 */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = Setting::get('site.locale', config('app.locale'));

        if (array_key_exists($locale, config('zeems.locales'))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
