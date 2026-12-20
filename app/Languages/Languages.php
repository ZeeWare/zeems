<?php

namespace App\Languages;

use App\Models\Setting;
use App\Support\Viewer;

/**
 * The languages the site is published in, and the one the current request
 * is in. See docs/FLERSPRAK.md.
 *
 * The main language is the setting "site.locale", as before languages
 * existed; "site.languages" lists every language with its name, region and
 * address prefix. A site with one language works exactly as it always has.
 *
 * In plugins and themes: Languages::current() is the language of the page
 * being shown, Languages::all() every language.
 */
final class Languages
{
    /** Language codes: "sv", "en", "pt-br". */
    public const CODE_PATTERN = '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/';

    /** Address prefixes: "en", "pt-br". */
    public const PREFIX_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Common languages, to fill in the form: code => [name, region]. */
    public const CATALOG = [
        'sv' => ['Svenska', 'sv-SE'],
        'en' => ['English', 'en-GB'],
        'de' => ['Deutsch', 'de-DE'],
        'fr' => ['Français', 'fr-FR'],
        'es' => ['Español', 'es-ES'],
        'it' => ['Italiano', 'it-IT'],
        'nl' => ['Nederlands', 'nl-NL'],
        'da' => ['Dansk', 'da-DK'],
        'nb' => ['Norsk bokmål', 'nb-NO'],
        'fi' => ['Suomi', 'fi-FI'],
        'is' => ['Íslenska', 'is-IS'],
        'pl' => ['Polski', 'pl-PL'],
        'pt' => ['Português', 'pt-PT'],
        'et' => ['Eesti', 'et-EE'],
        'lv' => ['Latviešu', 'lv-LV'],
        'lt' => ['Lietuvių', 'lt-LT'],
        'uk' => ['Українська', 'uk-UA'],
        'ar' => ['العربية', null],
        'he' => ['עברית', 'he-IL'],
        'fa' => ['فارسی', 'fa-IR'],
        'zh' => ['中文', 'zh-CN'],
        'ja' => ['日本語', 'ja-JP'],
    ];

    /** The main language's code. */
    public static function defaultCode(): string
    {
        return (string) Setting::get('site.locale', config('app.locale'));
    }

    public static function default(): Language
    {
        return self::all()[self::defaultCode()];
    }

    /**
     * Every language, in the site's order, by code. The main language comes
     * first until the languages have been ordered.
     *
     * @return array<string, Language>
     */
    public static function all(): array
    {
        $default = self::defaultCode();
        $stored = [];

        foreach ((array) Setting::get('site.languages', []) as $item) {
            $code = is_array($item) ? (string) ($item['code'] ?? '') : '';

            if (preg_match(self::CODE_PATTERN, $code) && ! isset($stored[$code])) {
                $stored[$code] = $item;
            }
        }

        if (! isset($stored[$default])) {
            $stored = [$default => ['code' => $default]] + $stored;
        }

        $languages = [];
        foreach ($stored as $code => $item) {
            $languages[$code] = self::make($item, $code === $default);
        }

        return $languages;
    }

    /** Every language has a prefix, the main one too: "/sv/om-oss", with a language choice on "/". */
    public static function prefixesEverywhere(): bool
    {
        return (bool) Setting::get('site.prefix_main', false) && self::isMultilingual();
    }

    /** More than one language: the site gets prefixes, hreflang and a language switcher. */
    public static function isMultilingual(): bool
    {
        return count(self::all()) > 1;
    }

    public static function find(?string $code): ?Language
    {
        return $code === null ? null : (self::all()[$code] ?? null);
    }

    /** A code if it is one of the site's languages, else the main language's. */
    public static function codeOrDefault(?string $code): string
    {
        return self::find($code)?->code ?? self::defaultCode();
    }

    /**
     * The published languages, which visitors, sitemaps and static builds see.
     *
     * @return array<string, Language>
     */
    public static function published(): array
    {
        return array_filter(self::all(), fn (Language $language) => $language->published);
    }

    /**
     * The languages the current viewer sees: the published ones, and for
     * signed-in staff also the unpublished.
     *
     * @return array<string, Language>
     */
    public static function visible(): array
    {
        return array_filter(self::all(), fn (Language $language) => $language->isVisible());
    }

    /** The language of the page being shown. In the admin and on the CLI, the main language. */
    public static function current(): Language
    {
        $code = app()->bound('zeems.language') ? app('zeems.language') : null;

        return self::find($code) ?? self::default();
    }

    public static function currentCode(): string
    {
        return self::current()->code;
    }

    /** Show the rest of the request in a language: its content, texts and dates. */
    public static function use(Language|string $language): Language
    {
        $language = $language instanceof Language ? $language : (self::find($language) ?? self::default());
        app()->instance('zeems.language', $language->code);
        app()->setLocale($language->code);

        return $language;
    }

    /** Run something in a language, then go back to the one before. */
    public static function in(Language|string $language, callable $callback): mixed
    {
        $before = app()->bound('zeems.language') ? app('zeems.language') : null;
        $locale = app()->getLocale();
        self::use($language);

        try {
            return $callback();
        } finally {
            if ($before === null) {
                app()->forgetInstance('zeems.language');
            } else {
                app()->instance('zeems.language', $before);
            }

            app()->setLocale($locale);
        }
    }

    /**
     * The language a site path is in, and the path without its prefix:
     * "en/about" gives English and "about". Unpublished languages only
     * count for signed-in staff, unless $all. When every language has a
     * prefix, a path without one gives the main language and the whole path:
     * see hasPrefix to tell.
     *
     * @return array{0: Language, 1: string}
     */
    public static function split(string $path, bool $all = false): array
    {
        $path = trim($path, '/');
        $first = strtolower(explode('/', $path, 2)[0]);

        foreach (self::all() as $language) {
            if ($language->hasPrefix && $language->prefix === $first && ($all || $language->published || Viewer::isStaff())) {
                return [$language, trim(substr($path, strlen($first)), '/')];
            }
        }

        return [self::default(), $path];
    }

    /**
     * Prefixes of the other languages, which the main language's pages and
     * content types may not use.
     *
     * @return list<string>
     */
    public static function prefixes(): array
    {
        return array_values(array_map(fn (Language $l) => $l->prefix, array_filter(self::all(), fn (Language $l) => ! $l->isDefault)));
    }

    /**
     * A site setting in the current language, such as the site's name:
     * "site.name.en", else "site.name".
     */
    public static function setting(string $key, mixed $default = null, ?string $code = null): mixed
    {
        $code ??= self::currentCode();

        if ($code !== self::defaultCode()) {
            $value = Setting::get($key.'.'.$code);

            if (filled($value)) {
                return $value;
            }
        }

        return Setting::get($key, $default);
    }

    /** @param  array<string, mixed>  $item */
    private static function make(array $item, bool $isDefault): Language
    {
        $code = (string) $item['code'];
        $prefix = (string) ($item['prefix'] ?? '');
        // Only the other languages can have a domain of their own; the main language is the site's.
        $domain = ! $isDefault ? self::normalizeDomain($item['domain'] ?? null) : null;

        return new Language(
            code: $code,
            name: (string) (($item['name'] ?? '') ?: (self::CATALOG[$code][0] ?? config('zeems.locales')[$code] ?? $code)),
            region: ($item['region'] ?? null) ?: (array_key_exists('name', $item) ? null : self::defaultRegion($code)),
            prefix: preg_match(self::PREFIX_PATTERN, $prefix) ? $prefix : $code,
            published: $isDefault || (bool) ($item['published'] ?? false),
            isDefault: $isDefault,
            hasPrefix: ! $isDefault && ! $domain || $isDefault && (bool) Setting::get('site.prefix_main', false) && count((array) Setting::get('site.languages', [])) > 1,
            domain: $domain,
            deployTarget: ! $isDefault && filled($item['deploy_target'] ?? null) ? (string) $item['deploy_target'] : null,
        );
    }

    /** "https://example.de", from "example.de" or "https://Example.de/": the scheme and host only. */
    public static function normalizeDomain(mixed $domain): ?string
    {
        if (! is_string($domain) || trim($domain) === '') {
            return null;
        }

        $domain = trim($domain);
        if (! str_contains($domain, '://')) {
            $domain = 'https://'.$domain;
        }

        $parts = parse_url($domain);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$|^localhost$/', $host)) {
            return null;
        }

        return $parts['scheme'].'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** Some language has a domain of its own. */
    public static function hasDomains(): bool
    {
        return array_filter(self::all(), fn (Language $l) => $l->domain !== null) !== [];
    }

    /** The language whose own domain a host is, if it is shown to this viewer. */
    public static function forHost(?string $host): ?Language
    {
        $host = strtolower((string) $host);

        foreach (self::all() as $language) {
            if ($language->domain && $language->host() === $host && $language->isVisible()) {
                return $language;
            }
        }

        return null;
    }

    /**
     * The main site's address, when languages have domains of their own:
     * links from them to the other languages must name it. Null when not
     * needed (no domains), so links stay relative to the request.
     */
    public static function mainUrl(): ?string
    {
        if (! self::hasDomains()) {
            return null;
        }

        if (app()->bound('zeems.static_main_url')) {
            return app('zeems.static_main_url');
        }

        return rtrim((string) (Setting::get('site.url') ?: config('app.url')), '/');
    }

    /** The main language before any languages were set up: og:locale stays as it was. */
    private static function defaultRegion(string $code): ?string
    {
        return match ($code) {
            'sv' => 'sv-SE',
            'en' => 'en-US',
            default => null,
        };
    }
}
