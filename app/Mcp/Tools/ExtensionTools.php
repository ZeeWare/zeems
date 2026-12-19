<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Packages\PackageException;
use App\Plugins\PluginManager;
use App\Plugins\PluginManifest;
use App\Theme\ThemeManager;
use App\Theme\ThemeManifest;

/** Installed plugins and themes: list, enable and disable, activate. Installing goes through the store and an administrator. */
final class ExtensionTools
{
    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('list_plugins')
            ->title('List plugins')
            ->description('Installed plugins, whether they are enabled, and errors.')
            ->permission(Permission::PLUGINS_MANAGE)
            ->readOnly()
            ->handle(function () {
                $plugins = app(PluginManager::class);
                $errors = $plugins->errors();

                return ['plugins' => collect($plugins->all())->map(fn ($p, $slug) => $p instanceof PluginManifest ? [
                    'slug' => $slug,
                    'name' => $p->name(),
                    'version' => $p->version(),
                    'description' => $p->description(),
                    'enabled' => $plugins->isEnabled($slug),
                    'error' => $errors[$slug] ?? $p->incompatibility(),
                ] : ['slug' => $slug, 'error' => $p->getMessage()])->values()->all()];
            }));

        foreach (['enable', 'disable'] as $action) {
            $registry->add(Tool::make("{$action}_plugin")
                ->title(ucfirst($action).' a plugin')
                ->description($action === 'enable' ? 'Enable an installed plugin: runs its migrations.' : 'Disable a plugin. Its settings and data are kept.')
                ->input(['slug' => ['type' => 'string', 'maxLength' => 64]], ['slug'])
                ->permission(Permission::PLUGINS_MANAGE)
                ->handle(function (array $args, Context $context) use ($action) {
                    $plugins = app(PluginManager::class);
                    $manifest = $plugins->find($args['slug']) ?? throw new ToolError(__('admin.plugins.errors.not_found', ['slug' => $args['slug']]));
                    $context->subject('plugin', null);

                    try {
                        $plugins->{$action}($manifest->slug);
                    } catch (PackageException $e) {
                        throw new ToolError($e->getMessage());
                    }

                    return ['slug' => $manifest->slug, 'enabled' => $plugins->isEnabled($manifest->slug)];
                }));
        }

        $registry->add(Tool::make('list_themes')
            ->title('List themes')
            ->description('Installed themes, and which one visitors see.')
            ->permission(Permission::THEMES_MANAGE)
            ->readOnly()
            ->handle(function () {
                $themes = app(ThemeManager::class);

                return ['active' => $themes->activeSetting(), 'themes' => collect($themes->all())->map(fn ($t, $slug) => $t instanceof ThemeManifest ? [
                    'slug' => $slug,
                    'name' => $t->name(),
                    'version' => $t->version(),
                    'description' => $t->description(),
                    'error' => $t->incompatibility(),
                ] : ['slug' => $slug, 'error' => $t->getMessage()])->values()->all()];
            }));

        $registry->add(Tool::make('activate_theme')
            ->title('Activate a theme')
            ->description('Show the site with another installed theme, to every visitor.')
            ->input(['slug' => ['type' => 'string', 'maxLength' => 64]], ['slug'])
            ->permission(Permission::THEMES_MANAGE)
            ->handle(function (array $args) {
                try {
                    app(ThemeManager::class)->use($args['slug']);
                } catch (PackageException $e) {
                    throw new ToolError($e->getMessage());
                }

                return ['active' => $args['slug']];
            }));
    }
}
