<?php

namespace App\Providers;

use App\Models\Setting;
use App\Theme\ThemeManager;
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
    }
}
