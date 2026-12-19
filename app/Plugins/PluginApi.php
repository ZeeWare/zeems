<?php

namespace App\Plugins;

use App\Blocks\Block;
use App\Blocks\BlockRegistry;
use App\Http\Middleware\SetAdminLocale;
use App\Http\Middleware\SetSiteLocale;
use App\Mcp\Registry as McpRegistry;
use App\Mcp\Tool;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * What a plugin can do, passed to Plugin::boot(). Everything a plugin adds
 * goes through here, so ZeeMS knows which plugin added it.
 */
final class PluginApi
{
    public function __construct(
        private readonly Plugin $plugin,
        private readonly Hooks $hooks,
        private readonly PluginManager $manager,
    ) {}

    /** Add a block type to the block editor. */
    public function block(Block $block): self
    {
        app(BlockRegistry::class)->register($block);

        return $this;
    }

    /** HTML at the end of <head> on every public page. The callback gets ['seo' => SeoMeta]. */
    public function head(callable|string $html, int $priority = 10): self
    {
        return $this->on('head', is_string($html) ? fn () => $html : $html, $priority);
    }

    /** HTML at the end of <body> on every public page. */
    public function bodyEnd(callable|string $html, int $priority = 10): self
    {
        return $this->on('body_end', is_string($html) ? fn () => $html : $html, $priority);
    }

    /** A card on the admin overview. The callback returns HTML or a view. */
    public function dashboardCard(callable $card, int $priority = 10): self
    {
        return $this->on('admin.dashboard', $card, $priority);
    }

    /** Run code at an action hook (see docs/PLUGINS.md for the list). */
    public function on(string $hook, callable $callback, int $priority = 10): self
    {
        $this->hooks->on($hook, $callback, $priority, $this->plugin->slug());

        return $this;
    }

    /** Change a value at a filter hook. */
    public function filter(string $hook, callable $callback, int $priority = 10): self
    {
        $this->hooks->filter($hook, $callback, $priority, $this->plugin->slug());

        return $this;
    }

    /**
     * Admin pages, at /admin/plugin/<slug>/…, for signed-in users with the
     * permission (administrators by default). Route names start with
     * "admin.plugin.<slug>.".
     */
    public function adminRoutes(Closure $routes, string $permission = 'plugins.manage'): self
    {
        Route::middleware(['web', SetAdminLocale::class, 'auth', 'auth.session', 'can:'.$permission])
            ->prefix('admin/plugin/'.$this->plugin->slug())
            ->name('admin.plugin.'.$this->plugin->slug().'.')
            ->group($routes);

        return $this;
    }

    /** A link in the admin menu, shown to users with the permission. */
    public function menu(string $label, string $route, string $permission = 'plugins.manage'): self
    {
        $this->manager->addMenuItem($this->plugin->slug(), $label, $route, $permission);

        return $this;
    }

    /** Public routes (forms, feeds, webhooks). They take precedence over pages with the same address. */
    public function routes(Closure $routes): self
    {
        Route::middleware(['web', SetSiteLocale::class])->group($routes);

        return $this;
    }

    /**
     * Extra files in the static build, such as a feed or a verification file.
     * The callback returns [relative path => contents].
     */
    public function staticFiles(callable $files): self
    {
        return $this->filter('static.files', fn (array $all) => $all + (array) $files());
    }

    /**
     * A tool for AI assistants on the MCP server. It is named
     * "<plugin>_<name>" (hyphens become underscores) and, like ZeeMS's own
     * tools, only offered to users with its permission. Calls are logged.
     */
    public function mcpTool(Tool $tool): self
    {
        app(McpRegistry::class)->addFromPlugin($this->plugin->slug(), $tool);

        return $this;
    }

    /** URL of a file in the plugin's assets/ folder. Works in both modes. */
    public function asset(string $file): string
    {
        return $this->manager->asset($this->plugin->slug(), $file);
    }

    public function plugin(): Plugin
    {
        return $this->plugin;
    }
}
