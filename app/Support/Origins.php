<?php

namespace App\Support;

use App\Languages\Languages;
use App\Models\Setting;

/**
 * The addresses the site is shown at: ZeeMS itself, the static site, the
 * languages' own domains and a headless front end, plus any the admin adds.
 * Forms and the API answer browsers on these origins.
 */
final class Origins
{
    /** @return list<string> "https://example.com", without a path. */
    public static function own(): array
    {
        $urls = [
            config('app.url'),
            Setting::get('site.url'),
            Setting::get('static.url'),
            Setting::get('forms.endpoint'),
            Setting::get('api.site_url'),
        ];

        foreach (Languages::all() as $language) {
            $urls[] = $language->domain;
        }

        foreach ((array) Setting::get('api.origins', []) as $origin) {
            $urls[] = $origin;
        }

        return array_values(array_unique(array_filter(array_map(fn ($url) => self::normalize($url), $urls))));
    }

    /** Whether a browser on this origin may use forms and the API. The request's own host always may. */
    public static function allows(?string $origin, ?string $requestHost = null): bool
    {
        $origin = self::normalize($origin);

        if ($origin === null) {
            return false;
        }

        if ($requestHost !== null && strcasecmp((string) parse_url($origin, PHP_URL_HOST), $requestHost) === 0) {
            return true;
        }

        return in_array($origin, self::own(), true);
    }

    /** "https://Example.com/path/" → "https://example.com". Null when it is not an http(s) address. */
    public static function normalize(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $parts = parse_url(trim($url));
        $scheme = strtolower($parts['scheme'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }

        return $scheme.'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
