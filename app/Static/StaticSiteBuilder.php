<?php

namespace App\Static;

use App\Http\Controllers\Front\PageController;
use App\Http\Controllers\Front\SeoFilesController;
use App\Languages\Language;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Page;
use App\Models\Redirect;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Theme\ThemeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Renders the whole site to plain files:
 *
 *   index.html, about/index.html, 404.html, sitemap.xml, robots.txt,
 *   themes/<theme>/…, _redirects, and an HTML fallback for each redirect.
 *
 * Pages are rendered by the same controllers and theme as dynamic mode, as an
 * anonymous visitor. The site is built in a temporary folder and swapped in
 * at the end, so visitors never see a half-built site.
 */
class StaticSiteBuilder
{
    /** Marks a folder as ZeeMS output, which is the only kind it replaces. */
    public const MARKER = '.zeems-build';

    private string $tmp;

    private string $baseUrl;

    private int $files = 0;

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(
        private readonly ThemeManager $themes,
        private readonly PageController $pages,
        private readonly SeoFilesController $seoFiles,
    ) {}

    /**
     * The main site, and a site of its own for each language with its own
     * domain.
     *
     * @param  (callable(string): void)|null  $progress  Called with each path as it is written.
     */
    public function build(?string $baseUrl = null, ?callable $progress = null): BuildResult
    {
        $started = microtime(true);
        $mainUrl = rtrim($baseUrl ?? StaticSite::baseUrl(), '/');
        $published = Languages::published();

        $main = $this->buildSite(StaticSite::outputPath(), $mainUrl, $mainUrl,
            array_filter($published, fn (Language $l) => $l->domain === null), $progress);
        $pages = $main['pages'];
        $files = $main['files'];
        $warnings = $main['warnings'];
        $sites = [];

        foreach (array_filter($published, fn (Language $l) => $l->domain !== null) as $language) {
            $site = $this->buildSite(StaticSite::outputPath($language->host()), $language->domain, $mainUrl, [$language->code => $language], $progress);
            $pages += $site['pages'];
            $files += $site['files'];
            array_push($warnings, ...$site['warnings']);
            $sites[$language->host()] = StaticSite::outputPath($language->host());
        }

        $result = new BuildResult(StaticSite::outputPath(), $mainUrl, $pages, $files, microtime(true) - $started, $warnings, $sites);
        StaticSite::recordBuild($result);

        return $result;
    }

    /**
     * One site: its languages' pages, special files, assets and redirects.
     *
     * @param  array<string, Language>  $languages
     * @return array{pages: int, files: int, warnings: list<string>}
     */
    private function buildSite(string $output, string $baseUrl, string $mainUrl, array $languages, ?callable $progress): array
    {
        $this->baseUrl = $baseUrl;
        $this->files = 0;
        $this->warnings = [];

        if (! filter_var($this->baseUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException("The static site URL is not valid: {$this->baseUrl}");
        }

        $this->guardOutput($output);
        $this->tmp = $output.'.tmp-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->tmp);

        $originalRequest = app('request');
        $originalLocale = app()->getLocale();
        app()->instance('zeems.static_build', true);
        // Links to the main site's languages from a language's own domain.
        app()->instance('zeems.static_main_url', $mainUrl);
        URL::forceRootUrl($this->baseUrl);
        URL::forceScheme(parse_url($this->baseUrl, PHP_URL_SCHEME));
        Languages::use(reset($languages) ?: Languages::default());

        try {
            $pages = $this->renderPages($languages, $progress);
            $this->renderSpecialFiles($progress);
            $this->copyAssets();
            $this->writeRedirects();
            $this->writePluginFiles();
            $this->write(self::MARKER, json_encode([
                'built_at' => now()->toIso8601String(),
                'url' => $this->baseUrl,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

            $this->swap($output);
        } catch (Throwable $e) {
            File::deleteDirectory($this->tmp);

            throw $e;
        } finally {
            app()->forgetInstance('zeems.static_build');
            app()->forgetInstance('zeems.static_main_url');
            URL::forceRootUrl(null);
            URL::forceScheme(null);
            app()->instance('request', $originalRequest);
            URL::setRequest($originalRequest);
            app()->setLocale($originalLocale);
            app()->forgetInstance('zeems.language');
        }

        return ['pages' => $pages, 'files' => $this->files, 'warnings' => $this->warnings];
    }

    /**
     * The site's languages: on the main site the main one at the root and
     * the others under their prefix; on a language's own domain, that one.
     *
     * @param  array<string, Language>  $languages
     */
    private function renderPages(array $languages, ?callable $progress): int
    {
        $count = 0;

        foreach ($languages as $language) {
            $count += Languages::in($language, fn () => $this->renderLanguage($language, $progress));
        }

        return $count;
    }

    private function renderLanguage(Language $language, ?callable $progress): int
    {
        $home = $language->path('/');
        $this->savePath($home, $language->hasPrefix
            ? $this->pages->show($this->request($home), ltrim($home, '/'))
            : $this->pages->home($this->request('/')), $progress);
        $count = 1;

        // Every language under its prefix: "/" is a page to choose one.
        if ($language->isDefault && $language->hasPrefix) {
            $this->savePath('/', $this->pages->home($this->request('/')), $progress);
            $count++;
        }

        $pages = Page::query()->published()->inLanguage($language->code)->where('is_home', false)->orderBy('slug')->get();

        foreach ($pages as $page) {
            $this->renderPath($page->path(), $progress);
            $count++;
        }

        // Content types: every archive page and every published entry.
        foreach (ContentType::cached() as $type) {
            if ($type->hasArchive()) {
                $pages = max(1, (int) ceil($type->listed()->count() / $type->perPage()));

                for ($page = 1; $page <= $pages; $page++) {
                    $this->renderPath($type->path($page), $progress);
                    $count++;
                }
            }

            // Category and tag pages, every page of each.
            foreach ($type->fieldList() as $field) {
                foreach (array_keys($type->terms($field)) as $slug) {
                    $query = $type->termQuery($field, $slug)['query'];
                    $pages = max(1, (int) ceil($query->count() / $type->perPage()));

                    for ($page = 1; $page <= $pages; $page++) {
                        $this->renderPath($type->termPath($field, $slug, $page), $progress);
                        $count++;
                    }
                }
            }

            if ($type->hasFeed()) {
                $this->renderPath($type->path().'/feed.xml', $progress);
            }

            foreach ($type->entries()->published()->inLanguage($type->contentLocale($language->code))->orderBy('slug')->get() as $entry) {
                $entry->setRelation('contentType', $type);
                $this->renderPath($entry->path(), $progress);
                $count++;
            }
        }

        return $count;
    }

    private function renderPath(string $path, ?callable $progress): void
    {
        $this->savePath($path, $this->pages->show($this->request($path), ltrim($path, '/')), $progress);
    }

    private function renderSpecialFiles(?callable $progress): void
    {
        // Static hosts (Netlify, Cloudflare Pages, GitHub Pages, …) serve 404.html for missing paths.
        $notFound = '/zeems-404-'.bin2hex(random_bytes(6));
        $response = $this->pages->show($this->request($notFound), ltrim($notFound, '/'));
        $this->write('404.html', $response->getContent());
        $progress && $progress('/404.html');

        foreach (['sitemap.xml' => 'sitemap', 'robots.txt' => 'robots'] as $file => $method) {
            URL::setRequest($this->request('/'.$file));
            $this->write($file, $this->seoFiles->{$method}()->getContent());
            $progress && $progress('/'.$file);
        }

        $favicon = public_path('favicon.ico');
        if (is_file($favicon)) {
            File::copy($favicon, $this->tmp.'/favicon.ico');
            $this->files++;
        }
    }

    /** Files plugins add with PluginApi::staticFiles(), such as feeds. */
    private function writePluginFiles(): void
    {
        foreach ((array) app(Hooks::class)->apply('static.files', []) as $path => $contents) {
            $path = ltrim(str_replace('\\', '/', (string) $path), '/');

            if ($path === '' || $path === self::MARKER || preg_match('~(^|/)\.\.(/|$)~', $path) || is_file($this->tmp.'/'.$path)) {
                continue; // Never outside the build, never over a page.
            }

            $this->write($path, (string) $contents);
        }
    }

    private function copyAssets(): void
    {
        $theme = $this->themes->active();
        $assets = $this->themes->path($theme, 'assets');

        if (is_dir($assets)) {
            File::copyDirectory($assets, $this->tmp.'/themes/'.$theme);
            $this->files += count(File::allFiles($assets));
        }

        foreach (app(PluginManager::class)->assetFolders() as $slug => $folder) {
            File::copyDirectory($folder, $this->tmp.'/plugins/'.$slug);
            $this->files += count(File::allFiles($folder));
        }

        $media = config('zeems.media.path');

        if (is_dir($media)) {
            File::copyDirectory($media, $this->tmp.'/'.config('zeems.media.url_prefix'));
            $this->files += count(File::allFiles($media));
        }
    }

    /**
     * Static hosts cannot run code, so redirects are written two ways:
     * a _redirects file (Netlify, Cloudflare Pages) and an HTML page at the old
     * address that forwards the visitor (everywhere else).
     */
    private function writeRedirects(): void
    {
        $lines = [];

        foreach (Redirect::query()->orderBy('from_path')->get() as $redirect) {
            $to = $redirect->to_path;
            $lines[] = "{$redirect->from_path} {$to} {$redirect->status_code}";

            $file = $this->fileFor($redirect->from_path);

            if (is_file($this->tmp.'/'.$file)) {
                $this->warnings[] = "Redirect from {$redirect->from_path} skipped: a page lives at that address.";

                continue;
            }

            $target = str_starts_with($to, '/') ? $this->baseUrl.$to : $to;
            $this->write($file, view('static.redirect', ['url' => $target])->render());
        }

        if ($lines) {
            $this->write('_redirects', implode("\n", $lines)."\n");
        }
    }

    private function savePath(string $path, Response $response, ?callable $progress): void
    {
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException("Rendering {$path} returned HTTP {$response->getStatusCode()}.");
        }

        $this->write($this->fileFor($path), (string) $response->getContent());
        $progress && $progress($path);
    }

    /** "/" → index.html, "/about" → about/index.html, so URLs need no ".html". */
    private function fileFor(string $path): string
    {
        $path = trim($path, '/');

        if ($path === '' || str_contains($path, '..')) {
            return 'index.html';
        }

        // Files such as feed.xml keep their name.
        if (preg_match('~\.(xml|json|txt)$~', $path)) {
            return $path;
        }

        return $path.'/index.html';
    }

    private function write(string $file, string $contents): void
    {
        $target = $this->tmp.'/'.$file;
        File::ensureDirectoryExists(dirname($target));
        File::put($target, $contents);
        $this->files++;
    }

    private function request(string $path): Request
    {
        $request = Request::create($this->baseUrl.$path, 'GET');
        // The sitemap and the like look at the request's host: a language's own domain or the main site.
        app()->instance('request', $request);
        URL::setRequest($request);

        return $request;
    }

    /** Refuse to replace a folder ZeeMS did not create. */
    private function guardOutput(string $output): void
    {
        if (is_dir($output) && ! is_file($output.'/'.self::MARKER) && count(scandir($output)) > 2) {
            throw new RuntimeException("{$output} already exists and was not created by ZeeMS. Empty it, or set ZEEMS_STATIC_PATH to another folder.");
        }
    }

    private function swap(string $output): void
    {
        $old = $output.'.old-'.bin2hex(random_bytes(4));

        if (is_dir($output)) {
            rename($output, $old);
        }

        rename($this->tmp, $output);

        if (is_dir($old)) {
            File::deleteDirectory($old);
        }
    }
}
