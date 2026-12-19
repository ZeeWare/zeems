<?php

namespace App\Static;

use App\Installer\InstallState;
use App\Jobs\BuildStaticSite;
use App\Models\Entry;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * The state of static mode: whether it is on, whether the built site is out
 * of date, and when to rebuild it.
 */
class StaticSite
{
    private static bool $buildQueued = false;

    public static function enabled(): bool
    {
        return Setting::get('site.mode', 'dynamic') === 'static';
    }

    /**
     * The folder the static site is built in. A language with its own domain
     * gets a site of its own, in a folder next to it: "static-example.de".
     */
    public static function outputPath(?string $host = null): string
    {
        return rtrim((string) config('zeems.static.path'), '/').($host !== null ? '-'.$host : '');
    }

    /** The address the static site is published at. */
    public static function baseUrl(): string
    {
        return rtrim((string) (Setting::get('static.url') ?: Setting::get('site.url') ?: config('app.url')), '/');
    }

    /**
     * Content changed. Remember that the static site is out of date and, with
     * automatic builds on, rebuild it once the current response has been sent.
     */
    public static function contentChanged(): void
    {
        if (! self::enabled() || ! InstallState::fromConfig()->isInstalled()) {
            return;
        }

        if (! Setting::get('static.dirty')) {
            Setting::put(['static.dirty' => true]);
        }

        if (Setting::get('static.auto_build', true) && ! self::$buildQueued) {
            self::$buildQueued = true;
            BuildStaticSite::dispatch()->afterResponse();
        }
    }

    /**
     * Out of date: content changed, or a scheduled page went live, since the last build.
     */
    public static function needsBuild(): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $last = self::lastBuild();

        if (! $last || Setting::get('static.dirty')) {
            return true;
        }

        // Scheduled pages and entries that have gone live since.
        $since = Carbon::parse($last['finished_at']);

        return Page::query()->published()->where('published_at', '>', $since)->exists()
            || Entry::query()->published()->where('published_at', '>', $since)->exists();
    }

    /**
     * @return array{finished_at: string, pages: int, files: int, seconds: float, url: string}|null
     */
    public static function lastBuild(): ?array
    {
        $build = Setting::get('static.last_build');

        return is_array($build) ? $build : null;
    }

    public static function recordBuild(BuildResult $result): void
    {
        Setting::put([
            'static.dirty' => false,
            'static.last_build' => [
                'finished_at' => now()->toIso8601String(),
                'pages' => $result->pages,
                'files' => $result->files,
                'seconds' => round($result->seconds, 2),
                'url' => $result->baseUrl,
            ],
        ]);
    }

    /** For tests: allow another automatic build in the same process. */
    public static function resetQueue(): void
    {
        self::$buildQueued = false;
    }
}
