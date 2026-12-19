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
 *     "screenshot": "screenshot.png"
 *   }
 *
 * Only name and version are required. The folder name is the theme's slug.
 * The screenshot is a file in the theme's assets/ folder. A top-level
 * "zeems" constraint is read as requires.zeems.
 */
final class ThemeManifest implements PackageManifest
{
    public const SLUG_PATTERN = '/^[a-z0-9][a-z0-9_-]*$/';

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

        return new self($slug, $path, $data);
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
