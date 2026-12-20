<?php

namespace App\Static;

use App\Http\Controllers\Front\PageController;
use App\Http\Controllers\Front\SeoFilesController;
use App\Languages\Language;
use App\Languages\Languages;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Theme\ThemeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Renders the site to plain files:
 *
 *   index.html, about/index.html, 404.html, sitemap.xml, robots.txt,
 *   themes/<theme>/…, _redirects, and an HTML fallback for each redirect.
 *
 * Pages are rendered by the same controllers and theme as dynamic mode, as an
 * anonymous visitor.
 *
 * A full build renders everything in a temporary folder and swaps it in at
 * the end, so visitors never see a half-built site. An incremental build
 * renders only what the change log (Changes) says was affected, in place,
 * each file replaced in one step. It is used whenever it is safe: the last
 * build is there, and nothing that shapes every page changed since
 * (Fingerprint); otherwise the build is a full one.
 */
class StaticSiteBuilder
{
    /** Marks a folder as ZeeMS output, which is the only kind it replaces. */
    public const MARKER = '.zeems-build';

    private string $tmp;

    private string $baseUrl;

    private int $files = 0;

    /** Writing into a live site: each file goes through a temporary name. */
    private bool $inPlace = false;

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> Files written in this site, relative to its folder. */
    private array $written = [];

    /** @var list<string> */
    private array $redirectFiles = [];

    /** @var list<string> */
    private array $pluginFiles = [];

    public function __construct(
        private readonly ThemeManager $themes,
        private readonly PageController $pages,
        private readonly SeoFilesController $seoFiles,
    ) {}

    /**
     * The main site, and a site of its own for each language with its own
     * domain. Only what changed is rendered, unless $full or a full build is
     * needed.
     *
     * @param  (callable(string): void)|null  $progress  Called with each path as it is written.
     */
    public function build(?string $baseUrl = null, ?callable $progress = null, bool $full = false): BuildResult
    {
        $lock = Cache::lock('zeems:static-build', 1800);

        try {
            $lock->block(600);
        } catch (Throwable) {
            throw new RuntimeException('Another build is running. Try again in a moment.');
        }

        try {
            return $this->run($baseUrl, $progress, $full);
        } finally {
            $lock->release();
        }
    }

    private function run(?string $baseUrl, ?callable $progress, bool $full): BuildResult
    {
        $started = microtime(true);
        $mainUrl = rtrim($baseUrl ?? StaticSite::baseUrl(), '/');
        $published = Languages::published();
        $changes = Changes::pending();
        $fingerprint = Fingerprint::current();

        $sites = [['output' => StaticSite::outputPath(), 'url' => $mainUrl, 'host' => null,
            'languages' => array_filter($published, fn (Language $l) => $l->domain === null)]];
        foreach (array_filter($published, fn (Language $l) => $l->domain !== null) as $language) {
            $sites[] = ['output' => StaticSite::outputPath($language->host()), 'url' => $language->domain, 'host' => $language->host(),
                'languages' => [$language->code => $language]];
        }

        $reason = $full ? 'asked' : $this->fullReason($sites, $changes, $fingerprint);
        $plan = $reason === null ? $this->plan((array) $changes) : null;

        $pages = $files = $removed = 0;
        $warnings = [];
        $domains = [];

        foreach ($sites as $site) {
            $done = $plan !== null
                ? $this->updateSite($site['output'], $site['url'], $mainUrl, $site['languages'], $plan, $fingerprint, $progress)
                : $this->buildSite($site['output'], $site['url'], $mainUrl, $site['languages'], $fingerprint, $progress);

            $pages += $done['pages'];
            $files += $done['files'];
            $removed += $done['removed'] ?? 0;
            array_push($warnings, ...$done['warnings']);

            if ($site['host'] !== null) {
                $domains[$site['host']] = $site['output'];
            }
        }

        // Changes made while building stay for the next build.
        if ($changes !== null && $changes !== []) {
            Changes::clear(end($changes)['id']);
        }

        $result = new BuildResult(StaticSite::outputPath(), $mainUrl, $pages, $files, microtime(true) - $started, $warnings, $domains,
            incremental: $plan !== null, removed: $removed, fullReason: $plan === null ? $reason : null);
        StaticSite::recordBuild($result);

        return $result;
    }

    /**
     * Why this build must render everything, or null when only the changes
     * need to be: first_build, everything, settings, scheduled, dynamic.
     *
     * @param  list<array{output: string, url: string}>  $sites
     * @param  list<array<string, mixed>>|null  $changes
     */
    private function fullReason(array $sites, ?array $changes, string $fingerprint): ?string
    {
        if (! StaticSite::enabled()) {
            return 'dynamic'; // Nothing was logged while the site was dynamic.
        }

        $last = StaticSite::lastBuild();

        foreach ($sites as $site) {
            $marker = self::marker($site['output']);

            if (! $last || $marker === null) {
                return 'first_build';
            }

            if (($marker['fingerprint'] ?? null) !== $fingerprint || ($marker['url'] ?? null) !== $site['url']) {
                return 'settings';
            }
        }

        if ($changes === null || Setting::get('static.full') || in_array('full', array_column($changes, 'kind'), true)) {
            return 'everything';
        }

        // A scheduled page that went live changes the menus.
        if (Page::query()->published()->where('published_at', '>', Carbon::parse($last['finished_at']))->exists()) {
            return 'scheduled';
        }

        return null;
    }

    /**
     * What an incremental build renders, from the change log.
     *
     * @param  list<array{kind: string, data: array<string, mixed>}>  $changes
     * @return array{pages: list<int>, entries: list<array<string, mixed>>, media: list<string>}
     */
    private function plan(array $changes): array
    {
        $plan = ['pages' => [], 'entries' => [], 'media' => []];

        foreach ($changes as $change) {
            match ($change['kind']) {
                'page' => $plan['pages'][] = (int) $change['data']['id'],
                'entry' => $plan['entries'][] = $change['data'],
                'media' => $plan['media'][] = (string) $change['data']['path'],
                default => null, // Redirects and the special files are written every time.
            };
        }

        // Scheduled entries that went live since the last build.
        $since = Carbon::parse(StaticSite::lastBuild()['finished_at']);
        foreach (Entry::query()->published()->where('published_at', '>', $since)->get(['id', 'content_type_id']) as $entry) {
            $plan['entries'][] = ['id' => $entry->id, 'type' => $entry->content_type_id, 'paths' => []];
        }

        $plan['pages'] = array_values(array_unique($plan['pages']));
        $plan['media'] = array_values(array_unique($plan['media']));

        return $plan;
    }

    /**
     * One site, rendered from scratch: its languages' pages, special files,
     * assets and redirects.
     *
     * @param  array<string, Language>  $languages
     * @return array{pages: int, files: int, warnings: list<string>}
     */
    private function buildSite(string $output, string $baseUrl, string $mainUrl, array $languages, string $fingerprint, ?callable $progress): array
    {
        $this->guardOutput($output);
        $this->start($output.'.tmp-'.bin2hex(random_bytes(4)), $baseUrl, inPlace: false);
        File::ensureDirectoryExists($this->tmp);

        try {
            $pages = $this->inBuildState($mainUrl, $languages, function () use ($languages, $fingerprint, $progress) {
                $pages = $this->renderPages($languages, $progress);
                $this->renderSpecialFiles($progress);
                $this->copyAssets();
                $this->writeRedirects();
                $this->writePluginFiles();
                $this->writeMarker($fingerprint);

                return $pages;
            });

            $this->swap($output);
        } catch (Throwable $e) {
            File::deleteDirectory($this->tmp);

            throw $e;
        }

        return ['pages' => $pages, 'files' => $this->files, 'warnings' => $this->warnings];
    }

    /**
     * One site, brought up to date in place: what the changes affect is
     * rendered again, what is gone is removed, and the special files,
     * redirects and assets are refreshed.
     *
     * @param  array<string, Language>  $languages
     * @param  array{pages: list<int>, entries: list<array<string, mixed>>, media: list<string>}  $plan
     * @return array{pages: int, files: int, removed: int, warnings: list<string>}
     */
    private function updateSite(string $output, string $baseUrl, string $mainUrl, array $languages, array $plan, string $fingerprint, ?callable $progress): array
    {
        $marker = self::marker($output) ?? [];
        $this->start($output, $baseUrl, inPlace: true);

        $result = $this->inBuildState($mainUrl, $languages, function () use ($languages, $plan, $marker, $fingerprint, $progress) {
            $pages = 0;
            $gone = [];

            foreach ($languages as $language) {
                $pages += Languages::in($language, fn () => $this->renderChanged($language, $plan, $progress));

                // Where changed entries were before: a new address, or no longer published.
                foreach ($plan['entries'] as $entry) {
                    if (isset($entry['paths'][$language->code])) {
                        $gone[] = $this->fileFor($entry['paths'][$language->code]);
                    }
                }
            }

            // Redirect pages and plugin files are written again from scratch.
            array_push($gone, ...(array) ($marker['redirects'] ?? []), ...(array) ($marker['plugin_files'] ?? []));
            $removed = $this->remove(array_diff(array_unique($gone), $this->written));

            $this->renderSpecialFiles($progress);
            $this->syncAssets();
            $this->writeRedirects();
            $this->writePluginFiles();
            $this->writeMarker($fingerprint);

            return ['pages' => $pages, 'removed' => $removed];
        });

        return ['pages' => $result['pages'], 'files' => $this->files, 'removed' => $result['removed'], 'warnings' => $this->warnings];
    }

    private function start(string $folder, string $baseUrl, bool $inPlace): void
    {
        $this->baseUrl = $baseUrl;
        $this->tmp = $folder;
        $this->inPlace = $inPlace;
        $this->files = 0;
        $this->warnings = [];
        $this->written = [];
        $this->redirectFiles = [];
        $this->pluginFiles = [];

        if (! filter_var($this->baseUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException("The static site URL is not valid: {$this->baseUrl}");
        }
    }

    /**
     * Run $render as an anonymous visitor at the static site's address,
     * and put everything back afterwards.
     *
     * @param  array<string, Language>  $languages
     */
    private function inBuildState(string $mainUrl, array $languages, callable $render): mixed
    {
        $originalRequest = app('request');
        $originalLocale = app()->getLocale();
        app()->instance('zeems.static_build', true);
        // Links to the main site's languages from a language's own domain.
        app()->instance('zeems.static_main_url', $mainUrl);
        URL::forceRootUrl($this->baseUrl);
        URL::forceScheme(parse_url($this->baseUrl, PHP_URL_SCHEME));
        Languages::use(reset($languages) ?: Languages::default());

        try {
            return $render();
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
        $this->renderHome($language, $progress);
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
            foreach ($this->listingPaths($type) as [$path, $isPage]) {
                $this->renderPath($path, $progress);
                $count += (int) $isPage;
            }

            foreach ($type->entries()->published()->inLanguage($type->contentLocale($language->code))->orderBy('slug')->get() as $entry) {
                $entry->setRelation('contentType', $type);
                $this->renderPath($entry->path(), $progress);
                $count++;
            }
        }

        return $count;
    }

    /**
     * In one language: what the changes affect. A page is rendered again
     * when its content changed; for an entry, the entry in every language,
     * its type's lists, category and tag pages and feed, the entries that
     * link to it or that it links to, and pages with a list of entries; for
     * a media file, the pages and entries that show it.
     *
     * @param  array{pages: list<int>, entries: list<array<string, mixed>>, media: list<string>}  $plan
     */
    private function renderChanged(Language $language, array $plan, ?callable $progress): int
    {
        /** @var array<string, bool> $paths Path => whether it counts as a page. */
        $paths = [];
        $code = $language->code;
        $home = $language->path('/');

        $addPage = function (Page $page) use (&$paths, $home) {
            $paths[$page->is_home ? $home : $page->path()] = true;
        };
        $addEntry = function (Entry $entry) use (&$paths, $code) {
            $type = $entry->contentType;
            if ($type && $entry->locale === $type->contentLocale($code)) {
                $paths[$entry->path()] = true;
            }
        };

        Page::query()->published()->inLanguage($code)->whereIn('id', $plan['pages'])->get()->each($addPage);

        if ($plan['entries'] !== []) {
            $typeIds = array_unique(array_map(fn ($e) => (int) ($e['type'] ?? 0), $plan['entries']));
            $types = array_filter(ContentType::cached(), fn (ContentType $t) => in_array($t->id, $typeIds, true));
            $handles = array_map(fn (ContentType $t) => $t->handle, $types);

            foreach ($types as $type) {
                foreach ($this->listingPaths($type) as [$path, $isPage]) {
                    $paths[$path] = $isPage;
                }
            }

            // The changed entries, in every language they are shown in.
            $changed = Entry::query()->published()->with('contentType')->whereIn('id', array_column($plan['entries'], 'id'))->get();
            foreach ($changed as $entry) {
                foreach ($entry->translationSet(publishedOnly: true) as $translation) {
                    $translation->setRelation('contentType', $entry->contentType);
                    $addEntry($translation);
                }
            }

            // Types whose entries show these: they link to them, or these link to them.
            foreach (ContentType::cached() as $other) {
                $links = array_intersect(self::targets($other), $handles) !== []
                    || array_filter($types, fn (ContentType $t) => in_array($other->handle, self::targets($t), true)) !== [];

                if ($links) {
                    foreach ($other->entries()->published()->inLanguage($other->contentLocale($code))->get() as $entry) {
                        $entry->setRelation('contentType', $other);
                        $addEntry($entry);
                    }
                }
            }

            // Lists of entries in pages and entries.
            Page::query()->published()->inLanguage($code)->where('blocks', 'like', '%"type":"entries"%')->get()->each($addPage);
            Entry::query()->published()->with('contentType')->where('blocks', 'like', '%"type":"entries"%')->get()->each($addEntry);
        }

        // Pages and entries that show a media file. The file name is enough
        // to find them; a few too many is harmless.
        foreach ($plan['media'] as $path) {
            $name = '%'.basename($path).'%';

            Page::query()->published()->inLanguage($code)
                ->where(fn ($q) => $q->where('blocks', 'like', $name)->orWhere('og_image', 'like', $name))->get()->each($addPage);
            Entry::query()->published()->with('contentType')
                ->where(fn ($q) => $q->where('fields', 'like', $name)->orWhere('blocks', 'like', $name)->orWhere('og_image', 'like', $name))
                ->get()->each($addEntry);
        }

        $count = 0;
        ksort($paths);

        foreach ($paths as $path => $isPage) {
            if ($path === $home) {
                $this->renderHome($language, $progress);
            } else {
                $this->renderPath($path, $progress);
            }
            $count += (int) $isPage;
        }

        return $count;
    }

    /**
     * A type's lists: every page of its archive, of each category and tag
     * page, and its feed.
     *
     * @return list<array{0: string, 1: bool}> Path, and whether it counts as a page.
     */
    private function listingPaths(ContentType $type): array
    {
        $paths = [];

        if ($type->hasArchive()) {
            $pages = max(1, (int) ceil($type->listed()->count() / $type->perPage()));

            for ($page = 1; $page <= $pages; $page++) {
                $paths[] = [$type->path($page), true];
            }
        }

        // Category and tag pages, every page of each.
        foreach ($type->fieldList() as $field) {
            foreach (array_keys($type->terms($field)) as $slug) {
                $query = $type->termQuery($field, $slug)['query'];
                $pages = max(1, (int) ceil($query->count() / $type->perPage()));

                for ($page = 1; $page <= $pages; $page++) {
                    $paths[] = [$type->termPath($field, $slug, $page), true];
                }
            }
        }

        if ($type->hasFeed()) {
            $paths[] = [$type->path().'/feed.xml', false];
        }

        return $paths;
    }

    /**
     * The handles of the types a type's relation fields point to, also
     * inside groups.
     *
     * @return list<string>
     */
    private static function targets(ContentType $type): array
    {
        $found = [];
        $walk = function (array $fields) use (&$walk, &$found) {
            foreach ($fields as $field) {
                if (! is_array($field)) {
                    continue;
                }
                if (($field['type'] ?? null) === 'entry' && is_string($field['target'] ?? null)) {
                    $found[] = $field['target'];
                }
                if (is_array($field['fields'] ?? null)) {
                    $walk($field['fields']);
                }
            }
        };
        $walk((array) $type->getAttribute('fields'));

        return array_values(array_unique($found));
    }

    private function renderHome(Language $language, ?callable $progress): void
    {
        $home = $language->path('/');
        $this->savePath($home, $language->hasPrefix
            ? $this->pages->show($this->request($home), ltrim($home, '/'))
            : $this->pages->home($this->request('/')), $progress);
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
        if (is_file($favicon) && ! $this->inPlace) {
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
            $this->pluginFiles[] = $path;
        }
    }

    /** @return array<string, string> Source folder => folder in the build. */
    private function assetFolders(): array
    {
        $theme = $this->themes->active();
        $folders = [$this->themes->path($theme, 'assets') => 'themes/'.$theme];

        foreach (app(PluginManager::class)->assetFolders() as $slug => $folder) {
            $folders[$folder] = 'plugins/'.$slug;
        }

        $folders[(string) config('zeems.media.path')] = (string) config('zeems.media.url_prefix');

        return $folders;
    }

    private function copyAssets(): void
    {
        foreach ($this->assetFolders() as $source => $target) {
            if (is_dir($source)) {
                File::copyDirectory($source, $this->tmp.'/'.$target);
                $this->files += count(File::allFiles($source));
            }
        }
    }

    /**
     * Bring the asset folders in a live site up to date: copy new and
     * changed files, remove deleted ones.
     */
    private function syncAssets(): void
    {
        foreach ($this->assetFolders() as $source => $target) {
            $target = $this->tmp.'/'.$target;
            $wanted = [];

            foreach (is_dir($source) ? File::allFiles($source) : [] as $file) {
                $relative = $file->getRelativePathname();
                $wanted[$relative] = true;
                $copy = $target.'/'.$relative;

                if (! is_file($copy) || filesize($copy) !== $file->getSize() || filemtime($copy) < $file->getMTime()) {
                    File::ensureDirectoryExists(dirname($copy));
                    File::copy($file->getPathname(), $copy.'.zeems-tmp');
                    rename($copy.'.zeems-tmp', $copy);
                    $this->files++;
                }
            }

            foreach (is_dir($target) ? File::allFiles($target) : [] as $file) {
                if (! isset($wanted[$file->getRelativePathname()])) {
                    File::delete($file->getPathname());
                    $this->pruneFolders(dirname($file->getPathname()));
                }
            }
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
            $this->redirectFiles[] = $file;
        }

        if ($lines) {
            $this->write('_redirects', implode("\n", $lines)."\n");
        } elseif ($this->inPlace && is_file($this->tmp.'/_redirects')) {
            File::delete($this->tmp.'/_redirects');
        }
    }

    /** What the next incremental build needs to know about this one. */
    private function writeMarker(string $fingerprint): void
    {
        $this->write(self::MARKER, json_encode([
            'built_at' => now()->toIso8601String(),
            'url' => $this->baseUrl,
            'fingerprint' => $fingerprint,
            'redirects' => $this->redirectFiles,
            'plugin_files' => $this->pluginFiles,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    /** @return array<string, mixed>|null The marker of a built site. */
    public static function marker(string $output): ?array
    {
        $file = $output.'/'.self::MARKER;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * Remove files from a live site, and folders left empty.
     *
     * @param  iterable<string>  $files
     */
    private function remove(iterable $files): int
    {
        $removed = 0;

        foreach ($files as $file) {
            $path = $this->tmp.'/'.$file;

            if ($file !== '' && ! str_contains($file, '..') && is_file($path)) {
                File::delete($path);
                $this->pruneFolders(dirname($path));
                $removed++;
            }
        }

        return $removed;
    }

    private function pruneFolders(string $folder): void
    {
        $root = rtrim($this->tmp, '/');

        while (str_starts_with($folder, $root.'/') && is_dir($folder) && count(scandir($folder)) === 2) {
            rmdir($folder);
            $folder = dirname($folder);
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

        if ($this->inPlace) {
            // Visitors get the old file or the new one, never half of it.
            File::put($target.'.zeems-tmp', $contents);
            rename($target.'.zeems-tmp', $target);
        } else {
            File::put($target, $contents);
        }

        $this->files++;
        $this->written[] = $file;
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
