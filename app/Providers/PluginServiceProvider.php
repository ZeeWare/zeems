<?php

namespace App\Providers;

use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Support\ServiceProvider;

/**
 * Boots the enabled plugins, after ZeeMS itself. Registered last, so plugins
 * can use everything ZeeMS sets up, and their routes come before the
 * catch-all page route.
 */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Hooks::class);
        $this->app->singleton(PluginManager::class, fn ($app) => new PluginManager(
            (string) config('zeems.plugins.path'),
            $app->make(Hooks::class),
            (bool) config('zeems.plugins.safe_mode'),
        ));
    }

    public function boot(): void
    {
        $this->app->make(PluginManager::class)->bootAll();
    }
}
