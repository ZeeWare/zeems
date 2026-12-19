<?php

namespace App\Theme;

use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\Facades\View;

/**
 * Finds themes in the themes/ folder and points the "theme::" view namespace
 * at the active one. Templates a theme leaves out come from the default theme.
 */
class ThemeManager
{
    public const DEFAULT = 'zee-starter';

    private bool $activated = false;

    public function __construct(private readonly string $path) {}

    public function path(?string $theme = null, string $file = ''): string
    {
        return rtrim($this->path.'/'.($theme ?? $this->active()).'/'.ltrim($file, '/'), '/');
    }

    public function active(): string
    {
        $theme = (string) Setting::get('theme.active', self::DEFAULT);

        return $this->exists($theme) ? $theme : self::DEFAULT;
    }

    public function exists(string $theme): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]*$/', $theme) === 1 && is_file($this->path($theme, 'theme.json'));
    }

    /**
     * Every installed theme's theme.json, keyed by folder name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        $themes = [];

        foreach (glob($this->path.'/*/theme.json') ?: [] as $file) {
            $themes[basename(dirname($file))] = json_decode((string) file_get_contents($file), true) ?: [];
        }

        ksort($themes);

        return $themes;
    }

    /** @return array<string, mixed> */
    public function manifest(?string $theme = null): array
    {
        return $this->all()[$theme ?? $this->active()] ?? [];
    }

    public function activate(): void
    {
        if ($this->activated) {
            return;
        }

        $paths = array_unique([
            $this->path($this->active(), 'templates'),
            $this->path(self::DEFAULT, 'templates'),
        ]);

        View::replaceNamespace('theme', $paths);

        View::composer('theme::*', function ($view) {
            $view->with([
                'theme' => $this,
                'site' => [
                    'name' => Setting::get('site.name', config('app.name')),
                    'tagline' => Setting::get('site.tagline'),
                    'locale' => app()->getLocale(),
                ],
                'navigation' => Page::query()->published()
                    ->orderByDesc('is_home')->orderBy('title')
                    ->limit(8)->get(['id', 'title', 'slug', 'is_home']),
            ]);
        });

        $this->activated = true;
    }

    /** URL of a file in the active theme's assets/ folder. */
    public function asset(string $file): string
    {
        $version = $this->manifest()['version'] ?? '1';

        return url('themes/'.$this->active().'/'.ltrim($file, '/')).'?v='.rawurlencode((string) $version);
    }
}
