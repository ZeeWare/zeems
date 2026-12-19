<?php

namespace App\Plugins;

/**
 * A plugin's plugin.json:
 *
 *   {
 *     "name": "Site verification",
 *     "version": "1.0.0",
 *     "description": {"en": "…", "sv": "…"},
 *     "author": "ZeeMS", "homepage": "https://…", "license": "GPL-3.0-or-later",
 *     "requires": {"zeems": ">=0.1", "php": ">=8.3", "extensions": ["curl"]},
 *     "namespace": "ZeemsPlugins\\SiteVerification\\",
 *     "class": "ZeemsPlugins\\SiteVerification\\Plugin",
 *     "settings": [{"key": "google", "type": "text", "label": {"en": "…", "sv": "…"}}]
 *   }
 *
 * Only name and version are required. The folder name is the plugin's slug.
 * Texts can be a string or an object with one string per language.
 */
final class PluginManifest
{
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const SETTING_TYPES = ['text', 'textarea', 'url', 'email', 'number', 'checkbox', 'select', 'password'];

    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(
        public readonly string $slug,
        public readonly string $path,
        private readonly array $data,
    ) {}

    public static function fromDirectory(string $path): self
    {
        $path = rtrim($path, '/\\');
        $slug = basename($path);

        if (! preg_match(self::SLUG_PATTERN, $slug) || strlen($slug) > 64) {
            throw new PluginException(__('admin.plugins.errors.bad_slug', ['slug' => $slug]));
        }

        $file = $path.'/plugin.json';
        if (! is_file($file)) {
            throw new PluginException(__('admin.plugins.errors.no_manifest', ['slug' => $slug]));
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data)) {
            throw new PluginException(__('admin.plugins.errors.bad_json', ['slug' => $slug, 'error' => json_last_error_msg()]));
        }

        return self::fromArray($slug, $path, $data);
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(string $slug, string $path, array $data): self
    {
        foreach (['name', 'version'] as $key) {
            if (! is_string($data[$key] ?? null) && ! is_array($data[$key] ?? null) || blank($data[$key] ?? null)) {
                throw new PluginException(__('admin.plugins.errors.missing', ['slug' => $slug, 'field' => $key]));
            }
        }

        if (! preg_match('/^\d+\.\d+(\.\d+)?([-+][0-9A-Za-z.-]+)?$/', (string) $data['version'])) {
            throw new PluginException(__('admin.plugins.errors.bad_version', ['slug' => $slug, 'version' => (string) $data['version']]));
        }

        $namespace = $data['namespace'] ?? null;
        if ($namespace !== null && (! is_string($namespace) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*\\\\$/', $namespace))) {
            throw new PluginException(__('admin.plugins.errors.bad_namespace', ['slug' => $slug]));
        }

        $class = $data['class'] ?? null;
        if ($class !== null && (! is_string($class) || ($namespace && ! str_starts_with($class, $namespace)))) {
            throw new PluginException(__('admin.plugins.errors.bad_class', ['slug' => $slug]));
        }

        foreach ((array) ($data['settings'] ?? []) as $field) {
            if (! is_array($field) || ! preg_match('/^[a-z][a-z0-9_]*$/', (string) ($field['key'] ?? '')) || ! in_array($field['type'] ?? 'text', self::SETTING_TYPES, true)) {
                throw new PluginException(__('admin.plugins.errors.bad_settings', ['slug' => $slug]));
            }
        }

        return new self($slug, $path, $data);
    }

    public function name(): string
    {
        return self::localized($this->data['name']);
    }

    public function version(): string
    {
        return (string) $this->data['version'];
    }

    public function description(): string
    {
        return self::localized($this->data['description'] ?? '');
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

    public function namespace(): ?string
    {
        return $this->data['namespace'] ?? null;
    }

    public function className(): ?string
    {
        return $this->data['class'] ?? null;
    }

    /** @return array{zeems?: string, php?: string, extensions?: list<string>} */
    public function requires(): array
    {
        return (array) ($this->data['requires'] ?? []);
    }

    /**
     * The settings form, texts in the current language.
     *
     * @return list<array{key: string, type: string, label: string, hint: string, default: mixed, options: array<string, string>}>
     */
    public function settings(): array
    {
        return array_map(fn (array $field) => [
            'key' => $field['key'],
            'type' => $field['type'] ?? 'text',
            'label' => self::localized($field['label'] ?? $field['key']),
            'hint' => self::localized($field['hint'] ?? ''),
            'default' => $field['default'] ?? null,
            'options' => array_map(fn ($label) => self::localized($label), (array) ($field['options'] ?? [])),
        ], array_values((array) ($this->data['settings'] ?? [])));
    }

    public function path(string $file = ''): string
    {
        return $this->path.($file !== '' ? '/'.ltrim($file, '/') : '');
    }

    /**
     * Why the plugin cannot run on this server, or null when it can.
     */
    public function incompatibility(): ?string
    {
        $requires = $this->requires();

        if (isset($requires['zeems']) && ! Version::satisfies((string) config('zeems.version'), (string) $requires['zeems'])) {
            return __('admin.plugins.errors.requires_zeems', ['constraint' => $requires['zeems'], 'version' => config('zeems.version')]);
        }

        if (isset($requires['php']) && ! Version::satisfies(PHP_VERSION, (string) $requires['php'])) {
            return __('admin.plugins.errors.requires_php', ['constraint' => $requires['php'], 'version' => PHP_VERSION]);
        }

        foreach ((array) ($requires['extensions'] ?? []) as $extension) {
            if (! extension_loaded((string) $extension)) {
                return __('admin.plugins.errors.requires_extension', ['extension' => $extension]);
            }
        }

        return null;
    }

    /** @param  string|array<string, string>  $text */
    private static function localized(string|array $text): string
    {
        if (is_string($text)) {
            return $text;
        }

        return (string) ($text[app()->getLocale()] ?? $text['en'] ?? reset($text) ?: '');
    }
}
