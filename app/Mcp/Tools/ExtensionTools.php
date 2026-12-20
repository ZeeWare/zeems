<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\Setting;
use App\Packages\PackageException;
use App\Plugins\PluginManager;
use App\Plugins\PluginManifest;
use App\Static\StaticSite;
use App\Theme\Fonts;
use App\Theme\ThemeManager;
use App\Theme\ThemeManifest;
use App\Theme\ThemeSettings;
use Illuminate\Support\Facades\Validator;

/** Installed plugins and themes: list, enable and disable, activate, and a theme's colors, fonts and logo. Installing goes through the store and an administrator. */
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

        $registry->add(Tool::make('get_theme_settings')
            ->title('Get the theme settings')
            ->description('The site\'s logo and icon, and the settings a theme offers (colors, fonts, sizes …) with their values, defaults and choices. Colors that are hard to read against each other are listed under contrast_problems.')
            ->input(['theme' => ['type' => 'string', 'maxLength' => 64, 'description' => 'A theme\'s slug. Leave out for the active theme.']])
            ->permission(Permission::THEMES_MANAGE)
            ->readOnly()
            ->handle(fn (array $args) => self::themeSettings(self::theme($args))));

        $registry->add(Tool::make('update_theme_settings')
            ->title('Change the theme settings')
            ->description('Change some of a theme\'s settings (see get_theme_settings for the keys and choices); the others stay as they are. Colors are #rrggbb, fonts one of the listed font keys. logo and icon are images from the media library, as "/media/…" (null removes them). reset: true goes back to the theme\'s defaults first.')
            ->input([
                'theme' => ['type' => 'string', 'maxLength' => 64],
                'values' => ['type' => 'object', 'description' => 'Setting key → new value.'],
                'logo' => ['type' => ['string', 'null']],
                'icon' => ['type' => ['string', 'null']],
                'reset' => ['type' => 'boolean'],
            ])
            ->permission(Permission::THEMES_MANAGE)
            ->handle(function (array $args) {
                $theme = self::theme($args);
                $settings = app(ThemeSettings::class);
                $changes = (array) ($args['values'] ?? []);

                if ($changes === [] && ! array_key_exists('logo', $args) && ! array_key_exists('icon', $args) && empty($args['reset'])) {
                    throw new ToolError(__('admin.ai.errors.nothing_to_change'));
                }

                $rules = $settings->rules($theme);
                foreach (array_keys($changes) as $key) {
                    if (! isset($rules[$key])) {
                        throw new ToolError(__('admin.theme_settings.errors.unknown', ['key' => $key]));
                    }
                }

                $images = array_intersect_key($args, ['logo' => true, 'icon' => true]);
                Validator::make($changes + $images, array_intersect_key($rules, $changes) + [
                    'logo' => ['nullable', 'string', 'max:255', $settings->imageRule()],
                    'icon' => ['nullable', 'string', 'max:255', $settings->imageRule()],
                ])->validate();

                foreach ($images as $name => $value) {
                    Setting::put(['site.'.$name => filled($value) ? ThemeSettings::relative($value) : null]);
                }
                if ($images !== []) {
                    StaticSite::contentChanged();
                }

                if (! empty($args['reset'])) {
                    $settings->reset($theme);
                }

                if ($changes !== [] || ! empty($args['reset'])) {
                    $settings->save($theme, $changes + (empty($args['reset']) ? $settings->values($theme) : []));
                }

                return self::themeSettings($theme);
            }));
    }

    private static function theme(array $args): string
    {
        $themes = app(ThemeManager::class);
        $theme = $args['theme'] ?? $themes->activeSetting();

        if (! $themes->find($theme)) {
            throw new ToolError(__('admin.themes.errors.not_found', ['slug' => $theme]));
        }

        return $theme;
    }

    private static function themeSettings(string $theme): array
    {
        $settings = app(ThemeSettings::class);
        $values = $settings->values($theme);
        $manifest = app(ThemeManager::class)->find($theme);

        return [
            'theme' => $theme,
            'active' => $theme === app(ThemeManager::class)->activeSetting(),
            'logo' => Setting::get('site.logo'),
            'icon' => Setting::get('site.icon'),
            'settings' => array_map(fn ($field) => array_filter([
                'key' => $field['key'],
                'type' => $field['type'],
                'label' => $field['label'],
                'group' => $field['group'] ?: null,
                'value' => $values[$field['key']],
                'default' => $field['default'],
                'choices' => $field['type'] === 'select' ? $field['options'] : null,
                'min' => $field['min'],
                'max' => $field['max'],
                'unit' => $field['unit'] ?: null,
                'dark_mode' => $field['scheme'] === 'dark' ? true : null,
            ], fn ($v) => $v !== null), $settings->fields($theme)),
            'fonts' => collect(Fonts::choices($manifest))->map(fn ($font) => $font['label'])->all(),
            'contrast_problems' => $settings->contrastProblems($theme),
        ];
    }
}
