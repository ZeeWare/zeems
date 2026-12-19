<?php

namespace App\Plugins;

use App\Content\CodeTypes;
use App\Installer\InstallState;
use App\Models\Setting;
use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Throwable;

/**
 * Finds plugins in plugins/<slug>/, enables and disables them, and boots the
 * enabled ones on every request.
 *
 * Settings: plugins.enabled (list of slugs) and plugin.<slug> (the plugin's
 * settings form). With ZEEMS_SAFE_MODE=true no plugin is booted, so a plugin
 * that breaks the admin can still be disabled.
 */
class PluginManager
{
    /** @var array<string, Plugin> Booted plugins by slug. */
    private array $booted = [];

    /** @var array<string, string> Boot errors by slug. */
    private array $errors = [];

    /** @var list<array{plugin: string, label: string, route: string, permission: string}> */
    private array $menu = [];

    /** @var array<string, PluginManifest|PluginException>|null */
    private ?array $discovered = null;

    /** @var array<string, true> */
    private array $autoloaded = [];

    public function __construct(
        private readonly string $directory,
        private readonly Hooks $hooks,
        private readonly bool $safeMode = false,
    ) {}

    public function directory(string $path = ''): string
    {
        return rtrim($this->directory, '/').($path !== '' ? '/'.ltrim($path, '/') : '');
    }

    public function safeMode(): bool
    {
        return $this->safeMode;
    }

    /**
     * Every plugin folder, valid or not.
     *
     * @return array<string, PluginManifest|PluginException>
     */
    public function all(): array
    {
        if ($this->discovered !== null) {
            return $this->discovered;
        }

        $found = [];

        foreach (is_dir($this->directory) ? File::directories($this->directory) : [] as $dir) {
            if (str_starts_with(basename($dir), '.')) {
                continue;
            }

            try {
                $manifest = PluginManifest::fromDirectory($dir);
                $found[$manifest->slug] = $manifest;
            } catch (PluginException $e) {
                $found[basename($dir)] = $e;
            }
        }

        uasort($found, fn ($a, $b) => strcasecmp(
            $a instanceof PluginManifest ? $a->name() : '',
            $b instanceof PluginManifest ? $b->name() : '',
        ));

        return $this->discovered = $found;
    }

    public function find(string $slug): ?PluginManifest
    {
        $plugin = $this->all()[$slug] ?? null;

        return $plugin instanceof PluginManifest ? $plugin : null;
    }

    /** @return list<string> */
    public function enabled(): array
    {
        return array_values(array_filter((array) Setting::get('plugins.enabled', []), 'is_string'));
    }

    public function isEnabled(string $slug): bool
    {
        return in_array($slug, $this->enabled(), true);
    }

    public function isBooted(string $slug): bool
    {
        return isset($this->booted[$slug]);
    }

    /** Errors from booting and from hooks in this request, by slug. */
    public function errors(): array
    {
        return $this->errors + $this->hooks->errors();
    }

    /**
     * Boot every enabled plugin. Called once per request, after ZeeMS itself
     * has booted. A plugin that fails is skipped and its error shown in the admin.
     */
    public function bootAll(): void
    {
        if ($this->safeMode || ! InstallState::fromConfig()->isInstalled()) {
            return;
        }

        try {
            $enabled = $this->enabled();
        } catch (Throwable) {
            return; // No database yet.
        }

        foreach ($enabled as $slug) {
            $manifest = $this->find($slug);

            if (! $manifest) {
                $this->errors[$slug] = __('admin.plugins.errors.missing_folder', ['slug' => $slug]);

                continue;
            }

            if ($reason = $manifest->incompatibility()) {
                $this->errors[$slug] = $reason;

                continue;
            }

            try {
                $this->boot($manifest);
            } catch (Throwable $e) {
                $this->hooks->forget($slug);
                $this->errors[$slug] = $e->getMessage();
                Log::error("Plugin {$slug} failed to boot: ".$e->getMessage(), ['exception' => $e]);
            }
        }
    }

    /**
     * Load and boot one plugin, whether it is enabled or not. Used to check a
     * plugin in a separate process after an update.
     */
    public function check(string $slug): void
    {
        $manifest = $this->find($slug) ?? throw new PluginException(__('admin.plugins.errors.not_found', ['slug' => $slug]));

        if ($reason = $manifest->incompatibility()) {
            throw new PluginException($reason);
        }

        // Enabled plugins were booted when this process started.
        if (isset($this->errors[$slug])) {
            throw new PluginException($this->errors[$slug]);
        }

        if (! $this->isBooted($slug)) {
            $this->boot($manifest);
        }
    }

    public function enable(string $slug): void
    {
        $manifest = $this->find($slug) ?? throw new PluginException(__('admin.plugins.errors.not_found', ['slug' => $slug]));

        if ($reason = $manifest->incompatibility()) {
            throw new PluginException($reason);
        }

        try {
            $plugin = $this->instance($manifest);
            $this->migrate($manifest);
            $plugin->activate();
        } catch (PluginException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new PluginException(__('admin.plugins.errors.enable_failed', ['name' => $manifest->name(), 'error' => $e->getMessage()]), previous: $e);
        }

        Setting::put(['plugins.enabled' => array_values(array_unique([...$this->enabled(), $slug]))]);

        // Content types the plugin brings along.
        if (is_dir($manifest->path('content-types'))) {
            CodeTypes::sync();
        }
    }

    public function disable(string $slug): void
    {
        if ($manifest = $this->find($slug)) {
            try {
                $this->instance($manifest)->deactivate();
            } catch (Throwable $e) {
                // Disabling must always work, even for a broken plugin.
                Log::warning("Plugin {$slug} failed to deactivate: ".$e->getMessage());
            }
        }

        $this->hooks->forget($slug);
        unset($this->booted[$slug]);

        Setting::put(['plugins.enabled' => array_values(array_diff($this->enabled(), [$slug]))]);
    }

    /**
     * Remove a disabled plugin: its uninstall(), its tables, its settings and its files.
     */
    public function delete(string $slug): void
    {
        if ($this->isEnabled($slug)) {
            throw new PluginException(__('admin.plugins.errors.disable_first'));
        }

        $path = $this->directory($slug);
        if (! preg_match(PluginManifest::SLUG_PATTERN, $slug) || ! is_dir($path)) {
            throw new PluginException(__('admin.plugins.errors.not_found', ['slug' => $slug]));
        }

        if ($manifest = $this->find($slug)) {
            try {
                $this->instance($manifest)->uninstall();
                $this->rollback($manifest);
            } catch (Throwable $e) {
                Log::warning("Plugin {$slug} failed to uninstall cleanly: ".$e->getMessage());
            }
        }

        $settings = (array) Setting::get('plugins.settings', []);
        unset($settings[$slug]);
        Setting::put(['plugins.settings' => $settings]);

        File::deleteDirectory($path);
        $this->discovered = null;
    }

    /**
     * A value from a plugin's settings, falling back to the default in plugin.json.
     */
    public function setting(string $slug, string $key, mixed $default = null): mixed
    {
        $manifest = $this->find($slug);
        $field = collect($manifest?->settings() ?? [])->firstWhere('key', $key);
        $stored = ((array) Setting::get('plugins.settings', []))[$slug][$key] ?? null;

        if ($stored === null || $stored === '') {
            return $field['default'] ?? $default;
        }

        if (($field['type'] ?? null) === 'password') {
            try {
                return Crypt::decryptString($stored);
            } catch (DecryptException) {
                return $default;
            }
        }

        return $stored;
    }

    /**
     * Save a plugin's settings form. Empty password fields keep the stored value.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveSettings(PluginManifest $manifest, array $input): void
    {
        $all = (array) Setting::get('plugins.settings', []);
        $previous = (array) ($all[$manifest->slug] ?? []);
        $values = [];

        foreach ($manifest->settings() as $field) {
            $value = $input[$field['key']] ?? null;

            $values[$field['key']] = match ($field['type']) {
                'checkbox' => (bool) $value,
                'number' => $value === null || $value === '' ? null : $value + 0,
                'password' => filled($value) ? Crypt::encryptString((string) $value) : ($previous[$field['key']] ?? null),
                default => $value === null ? null : trim((string) $value),
            };
        }

        $all[$manifest->slug] = $values;
        Setting::put(['plugins.settings' => $all]);
    }

    /** @return list<array{plugin: string, label: string, route: string, permission: string}> */
    public function menu(): array
    {
        return $this->menu;
    }

    public function addMenuItem(string $plugin, string $label, string $route, string $permission): void
    {
        $this->menu[] = compact('plugin', 'label', 'route', 'permission');
    }

    public function asset(string $slug, string $file): string
    {
        $version = $this->find($slug)?->version() ?? '1';

        return url('plugins/'.$slug.'/'.ltrim($file, '/')).'?v='.rawurlencode($version);
    }

    /** Booted plugins with an assets/ folder: these are copied into static builds. */
    public function assetFolders(): array
    {
        $folders = [];

        foreach ($this->booted as $slug => $plugin) {
            if (is_dir($plugin->path('assets'))) {
                $folders[$slug] = $plugin->path('assets');
            }
        }

        return $folders;
    }

    /** Forget what was found on disk, after a plugin was added or removed. */
    public function refresh(): void
    {
        $this->discovered = null;
    }

    private function boot(PluginManifest $manifest): void
    {
        $plugin = $this->instance($manifest);

        if (is_dir($views = $manifest->path('views'))) {
            View::addNamespace($manifest->slug, $views);
        }

        if (is_dir($lang = $manifest->path('lang'))) {
            Lang::addNamespace($manifest->slug, $lang);
        }

        $plugin->boot(new PluginApi($plugin, $this->hooks, $this));
        $this->booted[$manifest->slug] = $plugin;
    }

    private function instance(PluginManifest $manifest): Plugin
    {
        if (isset($this->booted[$manifest->slug])) {
            return $this->booted[$manifest->slug];
        }

        $this->autoload($manifest);
        $class = $manifest->className();

        if ($class === null) {
            return new Plugin($manifest);
        }

        if (! class_exists($class)) {
            throw new PluginException(__('admin.plugins.errors.class_missing', ['class' => $class]));
        }

        if (! is_subclass_of($class, Plugin::class)) {
            throw new PluginException(__('admin.plugins.errors.class_type', ['class' => $class]));
        }

        return new $class($manifest);
    }

    private function autoload(PluginManifest $manifest): void
    {
        if (isset($this->autoloaded[$manifest->slug])) {
            return;
        }

        // Libraries the plugin ships with.
        if (is_file($vendor = $manifest->path('vendor/autoload.php'))) {
            require_once $vendor;
        }

        if ($namespace = $manifest->namespace()) {
            $loader = new ClassLoader;
            $loader->addPsr4($namespace, $manifest->path('src'));
            $loader->register();
        }

        $this->autoloaded[$manifest->slug] = true;
    }

    private function migrate(PluginManifest $manifest): void
    {
        if (is_dir($path = $manifest->path('database/migrations'))) {
            $code = Artisan::call('migrate', ['--path' => $path, '--realpath' => true, '--force' => true]);

            if ($code !== 0) {
                throw new PluginException(trim(Artisan::output()));
            }
        }
    }

    private function rollback(PluginManifest $manifest): void
    {
        if (is_dir($path = $manifest->path('database/migrations'))) {
            Artisan::call('migrate:reset', ['--path' => $path, '--realpath' => true, '--force' => true]);
        }
    }
}
