<?php

namespace App\Languages;

use App\Support\Viewer;

/**
 * One language the site is published in. The main language has no prefix
 * in its addresses (/about), the others have theirs (/en/about).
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
    ) {}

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

    public function url(string $path = '/'): string
    {
        return url($this->path($path));
    }

    /** Visitors see it; unpublished languages only show for signed-in staff. */
    public function isVisible(): bool
    {
        return $this->published || Viewer::isStaff();
    }

    /** @return array{code: string, name: string, region: ?string, prefix: string, published: bool, default: bool, has_prefix: bool} */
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
        ];
    }
}
