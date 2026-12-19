<?php

namespace App\Providers;

use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Static\StaticSite;
use App\Support\Viewer;
use App\Theme\ThemeManager;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ThemeManager::class, fn () => new ThemeManager(base_path('themes')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Settings are memoized per request; start each application fresh.
        Setting::flush();

        // @staff … @endstaff: like @auth, but always false in static builds.
        // Themes should use it for anything meant for signed-in users only.
        Blade::if('staff', fn () => Viewer::isStaff());

        // Static mode: rebuild when anything that appears on the site changes.
        foreach ([Page::class, Redirect::class] as $model) {
            $model::saved(fn () => StaticSite::contentChanged());
            $model::deleted(fn () => StaticSite::contentChanged());
        }
    }
}
