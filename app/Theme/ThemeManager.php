<?php

namespace App\Theme;

use App\Auth\Permission;
use App\Content\CodeTypes;
use App\Languages\Alternates;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Page;
use App\Models\Setting;
use App\Packages\PackageException;
use App\Static\StaticSite;
use App\Support\Viewer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Throwable;

/**
 * Finds themes in the themes/ folder and points the "theme::" view namespace
 * at the active one. Templates a theme leaves out come from the default theme.
 *
 * An administrator can preview another theme on the site before activating
 * it: the theme is kept in their session, and only they see it. Static
 * builds always use the active theme.
 */
class ThemeManager
{
    public const DEFAULT = 'zee-starter';

    public const PREVIEW_SESSION_KEY = 'zeems.theme_preview';

    /** The theme the view namespace points at. */
    private ?string $activated = null;

    private bool $composer = false;

    /** @var array<string, ThemeManifest|PackageException>|null */
    private ?array $discovered = null;

    public function __construct(private readonly string $directory) {}

    public function directory(): string
    {
        return rtrim($this->directory, '/');
    }

    public function path(?string $theme = null, string $file = ''): string
    {
        return rtrim($this->directory().'/'.($theme ?? $this->active()).'/'.ltrim($file, '/'), '/');
    }

    /** The theme the site is shown with: the one being previewed, else the active one. */
    public function active(): string
    {
        return $this->previewing() ?? $this->activeSetting();
    }

    /** The theme visitors see, whatever is being previewed. */
    public function activeSetting(): string
    {
        $theme = (string) Setting::get('theme.active', self::DEFAULT);

        return $this->exists($theme) ? $theme : self::DEFAULT;
    }

    public function exists(string $theme): bool
    {
        return preg_match(ThemeManifest::SLUG_PATTERN, $theme) === 1 && is_file($this->path($theme, 'theme.json'));
    }

    /**
     * Every theme folder, valid or not, by slug.
     *
     * @return array<string, ThemeManifest|PackageException>
     */
    public function all(): array
    {
        if ($this->discovered !== null) {
            return $this->discovered;
        }

        $found = [];

        foreach (is_dir($this->directory()) ? File::directories($this->directory()) : [] as $dir) {
            if (str_starts_with(basename($dir), '.')) {
                continue;
            }

            try {
                $found[basename($dir)] = ThemeManifest::fromDirectory($dir);
            } catch (PackageException $e) {
                $found[basename($dir)] = $e;
            }
        }

        ksort($found);

        return $this->discovered = $found;
    }

    /** @return array<string, ThemeManifest> The themes that can be used. */
    public function valid(): array
    {
        return array_filter($this->all(), fn ($theme) => $theme instanceof ThemeManifest);
    }

    public function find(string $slug): ?ThemeManifest
    {
        $theme = $this->all()[$slug] ?? null;

        return $theme instanceof ThemeManifest ? $theme : null;
    }

    /** The manifest of the theme the site is shown with. */
    public function manifest(?string $theme = null): ?ThemeManifest
    {
        return $this->find($theme ?? $this->active());
    }

    /** Make a theme the one visitors see. */
    public function use(string $slug): void
    {
        $theme = $this->find($slug) ?? throw new PackageException(__('admin.themes.errors.not_found', ['slug' => $slug]));

        if ($reason = $theme->incompatibility()) {
            throw new PackageException($reason);
        }

        Setting::put(['theme.active' => $slug]);
        StaticSite::contentChanged();

        // Content types the theme brings along.
        if (is_dir($theme->path('content-types'))) {
            CodeTypes::sync();
        }
    }

    /** Remove a theme that is not in use. */
    public function delete(string $slug): void
    {
        if ($slug === $this->activeSetting() || $slug === self::DEFAULT) {
            throw new PackageException(__('admin.themes.errors.in_use'));
        }

        $path = $this->path($slug);
        if (! preg_match(ThemeManifest::SLUG_PATTERN, $slug) || ! is_dir($path)) {
            throw new PackageException(__('admin.themes.errors.not_found', ['slug' => $slug]));
        }

        File::deleteDirectory($path);
        $this->refresh();
    }

    /** The theme the signed-in administrator is previewing, if any. */
    public function previewing(): ?string
    {
        if (Viewer::isStaticBuild() || ! app()->bound('request') || ! request()->hasSession()) {
            return null;
        }

        try {
            $theme = request()->session()->get(self::PREVIEW_SESSION_KEY);

            return is_string($theme) && $this->find($theme) && auth()->user()?->can(Permission::THEMES_MANAGE) ? $theme : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function refresh(): void
    {
        $this->discovered = null;
    }

    public function activate(): void
    {
        $theme = $this->active();

        if ($this->activated === $theme) {
            return;
        }

        $paths = array_unique([
            $this->path($theme, 'templates'),
            $this->path(self::DEFAULT, 'templates'),
        ]);

        View::replaceNamespace('theme', $paths);
        View::flushFinderCache();

        // The theme's own texts, as __('theme::front.key'), from its lang/ folder.
        $lang = $this->path($theme, 'lang');
        app('translator')->addNamespace('theme', is_dir($lang) ? $lang : $this->path(self::DEFAULT, 'lang'));
        $this->activated = $theme;

        if ($this->composer) {
            return;
        }

        $this->composer = true;

        View::composer('theme::*', function ($view) {
            $language = Languages::current();
            $seo = $view->getData()['seo'] ?? null;
            $alternates = is_object($seo) && property_exists($seo, 'alternates') ? $seo->alternates : [];

            $view->with([
                'theme' => $this,
                'site' => [
                    'name' => Languages::setting('site.name', config('app.name')),
                    'tagline' => Languages::setting('site.tagline'),
                    'locale' => app()->getLocale(),
                    // The home page of the language being shown: "/" or "/en".
                    'home' => $language->url('/'),
                    // "rtl" for Arabic, Hebrew, Persian …
                    'dir' => $language->direction(),
                    // The logo from Appearance: ['url', 'width', 'height'] or null.
                    'logo' => app(ThemeSettings::class)->logo(),
                ],
                'navigation' => Page::query()->published()->inLanguage($language->code)
                    ->orderByDesc('is_home')->orderBy('title')
                    ->limit(8)->get(['id', 'locale', 'title', 'slug', 'is_home']),
                // Content types with an archive page, for the menu.
                'contentTypes' => array_values(array_filter(ContentType::cached(), fn (ContentType $t) => $t->hasArchive())),
                // Every language, linking to this page in it: for a language switcher.
                'languages' => Alternates::links($alternates),
                // This page's other languages, by code.
                'translations' => array_diff_key($alternates, [$language->code => true]),
            ]);
        });
    }

    /**
     * A value from the theme's settings (Themes → Customize), or its default
     * from theme.json: {{ $theme->setting('show_tagline') }}.
     */
    public function setting(string $key, mixed $default = null): mixed
    {
        return app(ThemeSettings::class)->get($key) ?? $default;
    }

    /** URL of a file in the active theme's assets/ folder. */
    public function asset(string $file, ?string $theme = null): string
    {
        $theme ??= $this->active();
        $version = $this->find($theme)?->version() ?? '1';

        return url('themes/'.$theme.'/'.ltrim($file, '/')).'?v='.rawurlencode($version);
    }
}
