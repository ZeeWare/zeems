<?php

namespace App\Theme;

use App\Packages\PackageException;
use App\Packages\PackageManifest;
use App\Packages\PackageType;
use App\Packages\Requirements;

/**
 * A theme's theme.json:
 *
 *   {
 *     "name": "Zee Starter",
 *     "version": "1.0.0",
 *     "description": {"en": "…", "sv": "…"},
 *     "author": "ZeeMS", "homepage": "https://…", "license": "GPL-3.0-or-later",
 *     "requires": {"zeems": ">=0.1", "php": ">=8.3"},
 *     "screenshot": "screenshot.png",
 *     "settings": [{"key": "accent", "type": "color", "label": {"en": "…"}, "default": "#1a73e8", "css": "--accent"}],
 *     "fonts": {"inter": {"name": "Inter", "family": "Inter", "fallback": "sans-serif",
 *                         "files": [{"src": "fonts/inter.woff2", "weight": "100 900"}]}}
 *   }
 *
 * Only name and version are required. The folder name is the theme's slug.
 * The screenshot is a file in the theme's assets/ folder. A top-level
 * "zeems" constraint is read as requires.zeems. Settings and fonts are
 * described in docs/THEMES.md.
 */
final class ThemeManifest implements PackageManifest
{
    public const SLUG_PATTERN = '/^[a-z0-9][a-z0-9_-]*$/';

    /** Setting types a theme can use. */
    public const SETTING_TYPES = ['color', 'font', 'number', 'select', 'checkbox', 'text', 'textarea', 'image'];

    /** Types whose value can be written to a CSS custom property. */
    public const CSS_TYPES = ['color', 'font', 'number', 'select', 'image'];

    /** @param  array<string, mixed>  $data */
    private function __construct(
        public readonly string $slug,
        public readonly string $path,
        private readonly array $data,
    ) {}

    public static function fromDirectory(string $path): self
    {
        $path = rtrim($path, '/\\');
        $slug = basename($path);
        $file = $path.'/theme.json';

        if (! is_file($file)) {
            throw new PackageException(__('admin.packages.errors.no_manifest', ['file' => 'theme.json', 'slug' => $slug]));
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data)) {
            throw new PackageException(__('admin.packages.errors.bad_json', ['file' => 'theme.json', 'slug' => $slug, 'error' => json_last_error_msg()]));
        }

        return self::fromArray($slug, $path, $data);
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(string $slug, string $path, array $data): self
    {
        if (! preg_match(self::SLUG_PATTERN, $slug) || strlen($slug) > 64) {
            throw new PackageException(__('admin.packages.errors.bad_slug', ['slug' => $slug]));
        }

        foreach (['name', 'version'] as $key) {
            if ((! is_string($data[$key] ?? null) && ! is_array($data[$key] ?? null)) || blank($data[$key] ?? null)) {
                throw new PackageException(__('admin.packages.errors.missing', ['file' => 'theme.json', 'slug' => $slug, 'field' => $key]));
            }
        }

        if (! preg_match('/^\d+\.\d+(\.\d+)?([-+][0-9A-Za-z.-]+)?$/', (string) $data['version'])) {
            throw new PackageException(__('admin.packages.errors.bad_version', ['slug' => $slug, 'version' => (string) $data['version']]));
        }

        if (! is_dir($path.'/templates')) {
            throw new PackageException(__('admin.themes.errors.no_templates', ['slug' => $slug]));
        }

        self::checkSettings($slug, $data);
        self::checkFonts($slug, $path, $data);

        return new self($slug, $path, $data);
    }

    /** @param  array<string, mixed>  $data */
    private static function checkSettings(string $slug, array $data): void
    {
        if (! isset($data['settings'])) {
            return;
        }

        $fail = fn (string $why) => throw new PackageException(__('admin.theme_settings.errors.bad_settings', ['slug' => $slug, 'reason' => $why]));

        if (! is_array($data['settings']) || ! array_is_list($data['settings'])) {
            $fail('"settings" must be a list');
        }

        $keys = [];
        foreach ($data['settings'] as $i => $field) {
            $key = is_array($field) ? ($field['key'] ?? null) : null;
            if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key)) {
                $fail("setting #{$i} needs a key of lower case letters, digits and _");
            }
            if (isset($keys[$key])) {
                $fail("the key \"{$key}\" is used twice");
            }
            $keys[$key] = true;

            $type = $field['type'] ?? 'text';
            if (! in_array($type, self::SETTING_TYPES, true)) {
                $fail("\"{$key}\" has an unknown type \"{$type}\"");
            }

            if (isset($field['css'])) {
                if (! is_string($field['css']) || ! preg_match('/^--[a-z0-9][a-z0-9-]*$/i', $field['css'])) {
                    $fail("\"{$key}\": css must be a custom property such as --accent");
                }
                if (! in_array($type, self::CSS_TYPES, true)) {
                    $fail("\"{$key}\": a {$type} setting cannot set a CSS property");
                }
            }

            if (isset($field['scheme']) && ! in_array($field['scheme'], ['light', 'dark'], true)) {
                $fail("\"{$key}\": scheme must be light or dark");
            }

            if ($type === 'select') {
                $options = $field['options'] ?? null;
                if (! is_array($options) || $options === [] || array_is_list($options)) {
                    $fail("\"{$key}\" needs options, as {\"value\": \"Label\"}");
                }
                foreach (array_keys($options) as $value) {
                    if (isset($field['css']) && ! preg_match('/^[A-Za-z0-9 #%.,()_-]{1,64}$/', (string) $value)) {
                        $fail("\"{$key}\": the option \"{$value}\" cannot be used in CSS");
                    }
                }
            }

            if ($type === 'color' && isset($field['default']) && ! preg_match('/^#[0-9a-f]{6}$/i', (string) $field['default'])) {
                $fail("\"{$key}\": a color's default must be written as #rrggbb");
            }

            if (isset($field['unit']) && ! preg_match('/^[a-z%]{0,4}$/', (string) $field['unit'])) {
                $fail("\"{$key}\": unknown unit");
            }

            if (isset($field['contrast_with']) && ! is_string($field['contrast_with'])) {
                $fail("\"{$key}\": contrast_with must be the key of another color");
            }
        }

        foreach ($data['settings'] as $field) {
            $other = $field['contrast_with'] ?? null;
            if ($other !== null && (($field['type'] ?? '') !== 'color' || ! in_array($other, array_column(array_filter($data['settings'], fn ($f) => ($f['type'] ?? '') === 'color'), 'key'), true))) {
                $fail("\"{$field['key']}\": contrast_with must name another color setting");
            }
        }
    }

    /** @param  array<string, mixed>  $data */
    private static function checkFonts(string $slug, string $path, array $data): void
    {
        if (! isset($data['fonts'])) {
            return;
        }

        $fail = fn (string $why) => throw new PackageException(__('admin.theme_settings.errors.bad_settings', ['slug' => $slug, 'reason' => $why]));

        if (! is_array($data['fonts']) || array_is_list($data['fonts'])) {
            $fail('"fonts" must be an object, by key');
        }

        foreach ($data['fonts'] as $key => $font) {
            if (! preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', (string) $key) || ! is_array($font)) {
                $fail("the font \"{$key}\" needs a key of lower case letters, digits and -");
            }
            if (! is_string($font['family'] ?? null) || ! preg_match('/^[A-Za-z0-9 _-]{1,64}$/', $font['family'])) {
                $fail("the font \"{$key}\" needs a family name");
            }
            if (isset($font['fallback']) && (! is_string($font['fallback']) || ! preg_match('/^[A-Za-z0-9 ,"_-]{1,200}$/', $font['fallback']))) {
                $fail("the font \"{$key}\" has a bad fallback");
            }
            if (! is_array($font['files'] ?? null) || $font['files'] === []) {
                $fail("the font \"{$key}\" needs files");
            }
            foreach ($font['files'] as $file) {
                $src = is_array($file) ? ($file['src'] ?? null) : null;
                if (! is_string($src) || ! preg_match('~^[A-Za-z0-9_./-]+\.woff2?$~', $src) || str_contains($src, '..') || ! is_file($path.'/assets/'.$src)) {
                    $fail("the font \"{$key}\" has a file that is not a .woff2 or .woff in assets/");
                }
                if (isset($file['weight']) && ! preg_match('/^\d{1,3}( \d{1,3})?$/', (string) $file['weight'])) {
                    $fail("the font \"{$key}\" has a bad weight");
                }
                if (isset($file['style']) && ! in_array($file['style'], ['normal', 'italic'], true)) {
                    $fail("the font \"{$key}\" has a bad style");
                }
            }
        }
    }

    public function type(): PackageType
    {
        return PackageType::Theme;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function name(): string
    {
        return Requirements::localized($this->data['name']);
    }

    public function version(): string
    {
        return (string) $this->data['version'];
    }

    public function description(): string
    {
        return Requirements::localized($this->data['description'] ?? '');
    }

    public function author(): string
    {
        return (string) ($this->data['author'] ?? '');
    }

    public function homepage(): ?string
    {
        $url = $this->data['homepage'] ?? null;

        return is_string($url) && preg_match('~^https?://~', $url) ? $url : null;
    }

    public function license(): string
    {
        return (string) ($this->data['license'] ?? '');
    }

    /** @return array{zeems?: string, php?: string, extensions?: list<string>} */
    public function requires(): array
    {
        $requires = (array) ($this->data['requires'] ?? []);

        if (! isset($requires['zeems']) && is_string($this->data['zeems'] ?? null)) {
            $requires['zeems'] = $this->data['zeems'];
        }

        return $requires;
    }

    /** The screenshot's path inside assets/, or null. */
    public function screenshot(): ?string
    {
        $file = $this->data['screenshot'] ?? null;

        return is_string($file) && preg_match('~^[A-Za-z0-9_./-]+\.(png|jpe?g|webp|avif|gif|svg)$~i', $file) && ! str_contains($file, '..')
            && is_file($this->path('assets/'.$file)) ? $file : null;
    }

    /**
     * The theme's settings, texts in the current language.
     *
     * @return list<array{key: string, type: string, label: string, hint: string, group: string, default: mixed,
     *     options: array<string, string>, css: ?string, scheme: ?string, min: ?float, max: ?float, step: ?float,
     *     unit: string, contrast_with: ?string}>
     */
    public function settings(): array
    {
        return array_map(function (array $field) {
            $type = $field['type'] ?? 'text';

            return [
                'key' => $field['key'],
                'type' => $type,
                'label' => Requirements::localized($field['label'] ?? $field['key']),
                'hint' => Requirements::localized($field['hint'] ?? ''),
                'group' => Requirements::localized($field['group'] ?? ''),
                'default' => match ($type) {
                    'color' => isset($field['default']) ? strtolower($field['default']) : null,
                    'checkbox' => (bool) ($field['default'] ?? false),
                    'font' => $field['default'] ?? 'system',
                    default => $field['default'] ?? null,
                },
                'options' => array_map(fn ($label) => Requirements::localized($label), (array) ($field['options'] ?? [])),
                'css' => $field['css'] ?? null,
                'scheme' => $field['scheme'] ?? null,
                'min' => isset($field['min']) ? (float) $field['min'] : null,
                'max' => isset($field['max']) ? (float) $field['max'] : null,
                'step' => isset($field['step']) ? (float) $field['step'] : null,
                'unit' => (string) ($field['unit'] ?? ''),
                'contrast_with' => $field['contrast_with'] ?? null,
            ];
        }, (array) ($this->data['settings'] ?? []));
    }

    /**
     * The theme's own fonts, by key.
     *
     * @return array<string, array{name: string, family: string, fallback: string, files: list<array{src: string, weight: string, style: string}>}>
     */
    public function fonts(): array
    {
        $fonts = [];

        foreach ((array) ($this->data['fonts'] ?? []) as $key => $font) {
            $fonts[(string) $key] = [
                'name' => Requirements::localized($font['name'] ?? $font['family']),
                'family' => $font['family'],
                'fallback' => $font['fallback'] ?? 'sans-serif',
                'files' => array_map(fn (array $file) => [
                    'src' => $file['src'],
                    'weight' => (string) ($file['weight'] ?? '400'),
                    'style' => $file['style'] ?? 'normal',
                ], $font['files']),
            ];
        }

        return $fonts;
    }

    public function path(string $file = ''): string
    {
        return $this->path.($file !== '' ? '/'.ltrim($file, '/') : '');
    }

    public function incompatibility(): ?string
    {
        return Requirements::check($this->requires());
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }
}
