<?php

namespace App\Providers;

use App\Api\Webhooks;
use App\Auth\Permission;
use App\Blocks\BlockRegistry;
use App\Blocks\Types;
use App\Media\MediaManager;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use App\Static\Changes;
use App\Store\Registry;
use App\Support\Viewer;
use App\Theme\ThemeManager;
use App\Updates\ProcessUpdateSteps;
use App\Updates\ReleaseFeed;
use App\Updates\UpdateSteps;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ThemeManager::class, fn () => new ThemeManager((string) config('zeems.themes.path')));
        $this->app->singleton(Registry::class, fn () => Registry::fromConfig());
        $this->app->singleton(ReleaseFeed::class, fn () => ReleaseFeed::fromConfig());
        $this->app->bind(UpdateSteps::class, ProcessUpdateSteps::class);
        $this->app->singleton(\App\Mcp\Registry::class);
        $this->app->bind(MediaManager::class, fn () => MediaManager::fromConfig());

        $this->app->singleton(BlockRegistry::class, function () {
            $registry = new BlockRegistry;

            foreach ([
                Types\TextBlock::class, Types\HeadingBlock::class, Types\ImageBlock::class,
                Types\ButtonBlock::class, Types\QuoteBlock::class, Types\FaqBlock::class,
                Types\EmbedBlock::class, Types\DividerBlock::class, Types\HtmlBlock::class, Types\EntriesBlock::class, Types\FormBlock::class,
            ] as $type) {
                $registry->register(new $type);
            }

            return $registry;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Settings are memoized per request; start each application fresh.
        Setting::flush();
        ContentType::flushCache();

        // The MCP server: per token (or address, before authentication).
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute((int) config('zeems.mcp.per_minute', 120))
            ->by(($token = $request->bearerToken()) ? hash('sha256', $token) : $request->ip()));

        // Forms: a few per minute and visitor, so nobody floods the inbox.
        RateLimiter::for('forms', fn (Request $request) => Limit::perMinute((int) config('zeems.forms.per_minute', 10))->by($request->ip()));

        // The headless API: per key (or address, without one).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('zeems.api.per_minute', 300))
            ->by(($key = $request->bearerToken() ?? $request->query('key')) ? hash('sha256', (string) $key) : $request->ip()));

        // Every permission is a gate: @can('pages.publish'), can:pages.publish.
        foreach (Permission::ALL as $permission) {
            Gate::define($permission, fn (User $user) => $user->roleEnum()->allows($permission));
        }

        // @staff … @endstaff: like @auth, but always false in static builds.
        // Themes should use it for anything meant for signed-in users only.
        Blade::if('staff', fn () => Viewer::isStaff());

        // Static mode: rebuild when anything that appears on the site changes.
        foreach ([Page::class, Redirect::class, Media::class, Entry::class, ContentType::class] as $model) {
            $model::saved(fn ($saved) => Changes::model($saved));
            $model::deleted(fn ($deleted) => Changes::model($deleted, deleted: true));

            // Headless front ends: tell them too.
            $model::saved(fn ($saved) => Webhooks::changed($saved));
            $model::deleted(fn ($deleted) => Webhooks::changed($deleted, deleted: true));
        }
    }
}
