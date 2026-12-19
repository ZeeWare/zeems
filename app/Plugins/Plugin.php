<?php

namespace App\Plugins;

use App\Models\Setting;

/**
 * The base class of a plugin's main class (the "class" in plugin.json).
 *
 *   class Plugin extends \App\Plugins\Plugin
 *   {
 *       public function boot(PluginApi $zee): void
 *       {
 *           $zee->head(fn () => '<meta name="example" content="'.e($this->setting('value')).'">');
 *       }
 *   }
 *
 * boot() runs on every request while the plugin is enabled. activate(),
 * deactivate() and uninstall() run once, when an administrator enables,
 * disables or deletes the plugin. The plugin's own migrations in
 * database/migrations run before activate() and are rolled back after uninstall().
 */
class Plugin
{
    public function __construct(public readonly PluginManifest $manifest) {}

    public function boot(PluginApi $zee): void {}

    public function activate(): void {}

    public function deactivate(): void {}

    public function uninstall(): void {}

    public function slug(): string
    {
        return $this->manifest->slug;
    }

    /** A value from the plugin's settings form, or the default from plugin.json. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return app(PluginManager::class)->setting($this->slug(), $key, $default);
    }

    public function path(string $file = ''): string
    {
        return $this->manifest->path($file);
    }
}
