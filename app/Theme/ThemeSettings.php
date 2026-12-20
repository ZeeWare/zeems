<?php

namespace App\Theme;

use App\Models\Media;
use App\Models\Setting;
use App\Static\StaticSite;

/**
 * A theme's settings, from the "settings" in its theme.json, and the site's
 * logo and icon.
 *
 * Values are stored per theme in the "theme.settings" setting, so switching
 * themes and back keeps them. A setting with "css" becomes a CSS custom
 * property, written into every page's <head> by <x-zeems.head />; the theme's
 * stylesheet uses it with var(--accent). The logo and icon belong to the
 * site, not the theme: every theme gets them.
 */
final class ThemeSettings
{
    public const COLOR_PATTERN = '/^#[0-9a-f]{6}$/';

    /** Media library images, as stored: "/media/2026/12/logo.png". */
    public const IMAGE_PATTERN = '~^/[A-Za-z0-9_-]+/[A-Za-z0-9_./-]+\.(png|jpe?g|gif|webp)$~i';

    public function __construct(private readonly ThemeManager $themes) {}

    /** @return list<array<string, mixed>> */
    public function fields(?string $theme = null): array
    {
        return $this->themes->manifest($theme)?->settings() ?? [];
    }

    /**
     * Every setting's value: what was saved, else the default.
     *
     * @return array<string, mixed>
     */
    public function values(?string $theme = null): array
    {
        $theme ??= $this->themes->active();
        $stored = (array) (((array) Setting::get('theme.settings', []))[$theme] ?? []);
        $values = [];

        foreach ($this->fields($theme) as $field) {
            $value = $stored[$field['key']] ?? null;
            $values[$field['key']] = $value !== null && $this->valid($field, $value, $theme) ? $value : $field['default'];
        }

        return $values;
    }

    public function get(string $key, ?string $theme = null): mixed
    {
        return $this->values($theme)[$key] ?? null;
    }

    /**
     * Laravel validation rules for the settings form, by key.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(?string $theme = null): array
    {
        $rules = [];

        foreach ($this->fields($theme) as $field) {
            $rules[$field['key']] = match ($field['type']) {
                'checkbox' => ['boolean'],
                'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'number' => array_values(array_filter(['nullable', 'numeric',
                    $field['min'] !== null ? 'min:'.$field['min'] : null,
                    $field['max'] !== null ? 'max:'.$field['max'] : null])),
                'select' => ['nullable', 'in:'.implode(',', array_keys($field['options']))],
                'font' => ['nullable', 'in:'.implode(',', array_keys(Fonts::choices($this->themes->manifest($theme))))],
                'image' => ['nullable', 'string', 'max:255', $this->imageRule()],
                'textarea' => ['nullable', 'string', 'max:5000'],
                default => ['nullable', 'string', 'max:500'],
            };
        }

        return $rules;
    }

    /** A rule that takes images from the media library. */
    public function imageRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (filled($value) && ! self::media(self::relative((string) $value))?->isImage()) {
                $fail(__('admin.theme_settings.errors.image'));
            }
        };
    }

    /**
     * Save the settings form for a theme. Empty values fall back to the default.
     *
     * @param  array<string, mixed>  $input
     */
    public function save(string $theme, array $input): void
    {
        $values = [];

        foreach ($this->fields($theme) as $field) {
            $value = $input[$field['key']] ?? null;

            $value = match ($field['type']) {
                'checkbox' => (bool) $value,
                'color' => filled($value) ? strtolower((string) $value) : null,
                'number' => $value === null || $value === '' ? null : $value + 0,
                'image' => filled($value) ? self::relative((string) $value) : null,
                default => $value === null || $value === '' ? null : trim((string) $value),
            };

            // Only what differs from the theme's default is kept, so a new
            // default in a theme update reaches sites that never changed it.
            if ($value !== null && $value !== $field['default']) {
                $values[$field['key']] = $value;
            }
        }

        $this->store($theme, $values);
    }

    /** Go back to the theme's defaults. */
    public function reset(string $theme): void
    {
        $this->store($theme, []);
    }

    /** @param  array<string, mixed>  $values */
    private function store(string $theme, array $values): void
    {
        $all = (array) Setting::get('theme.settings', []);

        if ($values === []) {
            unset($all[$theme]);
        } else {
            $all[$theme] = $values;
        }

        Setting::put(['theme.settings' => $all]);
        StaticSite::contentChanged();
    }

    /** Whether a stored value still fits the field, e.g. after a theme update changed its options. */
    private function valid(array $field, mixed $value, string $theme): bool
    {
        return match ($field['type']) {
            'color' => is_string($value) && preg_match(self::COLOR_PATTERN, $value) === 1,
            'number' => is_numeric($value)
                && ($field['min'] === null || $value >= $field['min'])
                && ($field['max'] === null || $value <= $field['max']),
            'select' => array_key_exists((string) $value, $field['options']),
            'font' => array_key_exists((string) $value, Fonts::choices($this->themes->manifest($theme))),
            'image' => is_string($value) && preg_match(self::IMAGE_PATTERN, $value) === 1,
            'checkbox' => is_bool($value),
            default => is_string($value),
        };
    }

    /**
     * The CSS for a theme's settings: @font-face rules for its own fonts and
     * a custom property for every setting with "css". The selectors are a
     * little more specific than a theme's own :root rules, so they win
     * wherever the theme's stylesheet is linked. Settings with "scheme":
     * "dark" apply in dark mode: when the visitor's device prefers it, unless
     * <html data-scheme="light">, and always with <html data-scheme="dark">.
     */
    public function css(?string $theme = null): string
    {
        $theme ??= $this->themes->active();
        $manifest = $this->themes->manifest($theme);

        if (! $manifest) {
            return '';
        }

        $css = '';

        foreach ($manifest->fonts() as $font) {
            foreach ($font['files'] as $file) {
                $css .= '@font-face{font-family:'.Fonts::quote($font['family'])
                    .';src:url("'.$this->themes->asset($file['src'], $theme).'") format("'.(str_ends_with($file['src'], '.woff') ? 'woff' : 'woff2').'")'
                    .';font-weight:'.$file['weight'].';font-style:'.$file['style'].';font-display:swap}';
            }
        }

        $values = $this->values($theme);
        $light = $dark = [];

        foreach ($manifest->settings() as $field) {
            if ($field['css'] === null) {
                continue;
            }

            $value = $this->cssValue($field, $values[$field['key']], $manifest);

            if ($value !== null) {
                if ($field['scheme'] === 'dark') {
                    $dark[] = $field['css'].':'.$value;
                } else {
                    $light[] = $field['css'].':'.$value;
                }
            }
        }

        if ($light !== []) {
            $css .= 'html:root{'.implode(';', $light).'}';
        }

        if ($dark !== []) {
            $rules = implode(';', $dark);
            $css .= '@media (prefers-color-scheme:dark){html:root:not([data-scheme=light]){'.$rules.'}}html:root[data-scheme=dark]{'.$rules.'}';
        }

        return $css;
    }

    /**
     * What the admin's live preview needs to write the same CSS in the browser.
     *
     * @return array{fields: list<array<string, mixed>>, fonts: array<string, string>}
     */
    public function previewData(?string $theme = null): array
    {
        $manifest = $this->themes->manifest($theme);

        return [
            'fields' => array_values(array_map(fn ($f) => [
                'key' => $f['key'], 'type' => $f['type'], 'css' => $f['css'], 'scheme' => $f['scheme'], 'unit' => $f['unit'],
            ], array_filter($this->fields($theme), fn ($f) => $f['css'] !== null))),
            'fonts' => array_map(fn ($font) => $font['stack'], Fonts::choices($manifest)),
        ];
    }

    private function cssValue(array $field, mixed $value, ThemeManifest $manifest): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field['type']) {
            'color' => preg_match(self::COLOR_PATTERN, (string) $value) ? (string) $value : null,
            'font' => Fonts::choices($manifest)[$value]['stack'] ?? null,
            'number' => is_numeric($value) ? ($value + 0).$field['unit'] : null,
            'select' => (string) $value,
            'image' => 'url("'.url((string) $value).'")',
            default => null,
        };
    }

    /**
     * The site's logo, for themes: ['url', 'width', 'height'] or null.
     *
     * @return array{url: string, width: ?int, height: ?int}|null
     */
    public function logo(): ?array
    {
        return $this->image('site.logo');
    }

    /** The site's icon (favicon), as for logo(). */
    public function icon(): ?array
    {
        return $this->image('site.icon');
    }

    private function image(string $setting): ?array
    {
        $path = Setting::get($setting);

        if (! is_string($path) || ! preg_match(self::IMAGE_PATTERN, $path)) {
            return null;
        }

        // A file deleted from the library is no longer shown.
        if (! $media = self::media($path)) {
            return null;
        }

        return [
            'url' => url($path),
            'path' => $path,
            'width' => $media->width,
            'height' => $media->height,
            'type' => $media->mime_type,
        ];
    }

    /** "https://example.com/media/a.png" → "/media/a.png", for addresses on this site. */
    public static function relative(string $url): string
    {
        $url = trim($url);
        $base = rtrim(url('/'), '/');

        if (str_starts_with($url, $base.'/')) {
            $url = substr($url, strlen($base));
        }

        return $url;
    }

    /** The library file at a "/media/…" address. */
    public static function media(string $path): ?Media
    {
        $prefix = '/'.trim((string) config('zeems.media.url_prefix'), '/').'/';

        if (! str_starts_with($path, $prefix) || ! preg_match(self::IMAGE_PATTERN, $path)) {
            return null;
        }

        return Media::query()->where('path', substr($path, strlen($prefix)))->first();
    }

    /**
     * The WCAG contrast ratio of two colors, from 1 to 21. Body text needs at
     * least 4.5, large text 3.
     */
    public static function contrast(string $a, string $b): float
    {
        $luminance = function (string $hex): float {
            $channels = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
            $linear = array_map(fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $channels);

            return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
        };

        [$high, $low] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return round(($high + 0.05) / ($low + 0.05), 2);
    }

    /**
     * Pairs of colors that are hard to read together.
     *
     * @return list<array{field: string, with: string, ratio: float}>
     */
    public function contrastProblems(?string $theme = null): array
    {
        $values = $this->values($theme);
        $problems = [];

        foreach ($this->fields($theme) as $field) {
            $other = $field['contrast_with'];
            if ($field['type'] === 'color' && $other && is_string($values[$field['key']] ?? null) && is_string($values[$other] ?? null)) {
                $ratio = self::contrast($values[$field['key']], $values[$other]);
                if ($ratio < 4.5) {
                    $problems[] = ['field' => $field['key'], 'with' => $other, 'ratio' => $ratio];
                }
            }
        }

        return $problems;
    }
}
