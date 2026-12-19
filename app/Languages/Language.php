<?php

namespace App\Languages;

use App\Support\Viewer;

/**
 * One language the site is published in. The main language has no prefix
 * in its addresses (/about), the others have theirs (/en/about), or a domain
 * of their own (https://example.de/about).
 */
final class Language
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly ?string $region,
        public readonly string $prefix,
        public readonly bool $published,
        public readonly bool $isDefault,
        // The main language has no prefix, unless the site gives every language one.
        public readonly bool $hasPrefix = true,
        // Its own domain, "https://example.de": no prefix, and its own static site.
        public readonly ?string $domain = null,
        // Where its static site is sent: a folder, bucket or Netlify site, by target type.
        public readonly ?string $deployTarget = null,
    ) {}

    /** Languages written from right to left. */
    public const RTL = ['ar', 'arc', 'ckb', 'dv', 'fa', 'ha', 'he', 'khw', 'ks', 'ps', 'sd', 'ur', 'yi'];

    /** "rtl" for Arabic, Hebrew, Persian …, "ltr" for the rest. */
    public function direction(): string
    {
        return in_array(explode('-', $this->code)[0], self::RTL, true) ? 'rtl' : 'ltr';
    }

    /** The host of its own domain: "example.de". */
    public function host(): ?string
    {
        return $this->domain ? strtolower((string) parse_url($this->domain, PHP_URL_HOST)) : null;
    }

    /** For hreflang and <html lang>: "sv-SE", or just "sv". */
    public function hreflang(): string
    {
        return $this->region ?: $this->code;
    }

    /** og:locale wants "sv_SE", not "sv". */
    public function ogLocale(): string
    {
        if ($this->region && str_contains($this->region, '-')) {
            [$language, $country] = explode('-', $this->region, 2);

            return strtolower($language).'_'.strtoupper($country);
        }

        return match ($this->code) {
            'sv' => 'sv_SE',
            'en' => 'en_US',
            default => $this->code,
        };
    }

    /** "" for the main language (unless every language has a prefix), "/en" for the others. */
    public function pathPrefix(): string
    {
        return $this->hasPrefix ? '/'.$this->prefix : '';
    }

    /** A site path in this language: "/about" becomes "/en/about", "/" becomes "/en". */
    public function path(string $path = '/'): string
    {
        $path = '/'.ltrim($path, '/');

        if (! $this->hasPrefix) {
            return $path;
        }

        return $path === '/' ? $this->pathPrefix() : $this->pathPrefix().$path;
    }

    /**
     * The full address of a path in this language: on its own domain, or
     * when another language has one, on the main site's address.
     */
    public function url(string $path = '/'): string
    {
        $path = $this->path($path);

        if ($this->domain) {
            return $this->domain.($path === '/' ? '' : $path);
        }

        if ($main = Languages::mainUrl()) {
            return $main.($path === '/' ? '' : $path);
        }

        return url($path);
    }

    /** A path as stored in redirects and compared: "/about", or the full address on its own domain. */
    public function link(string $path = '/'): string
    {
        return $this->domain ? $this->url($path) : $this->path($path);
    }

    /** Visitors see it; unpublished languages only show for signed-in staff. */
    public function isVisible(): bool
    {
        return $this->published || Viewer::isStaff();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'region' => $this->region,
            'prefix' => $this->prefix,
            'published' => $this->published,
            'default' => $this->isDefault,
            'has_prefix' => $this->hasPrefix,
            'domain' => $this->domain,
            'direction' => $this->direction(),
        ];
    }
}
