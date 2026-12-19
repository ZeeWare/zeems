<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\StoreRequest;
use App\Packages\PackageException;
use App\Packages\PackageType;
use App\Store\Registry as StoreRegistry;
use App\Store\RegistryPackage;
use App\Store\StoreInstaller;
use App\Store\Updates;

/**
 * The plugin and theme store. An AI assistant can search it and suggest
 * what to install or update, but only an administrator installs, in the
 * admin: code from the store runs on the server.
 */
final class StoreTools
{
    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('search_store')
            ->title('Search the store')
            ->description('Search the plugin and theme store. Shows whether each is installed, and why it cannot be installed when it does not run on this server.')
            ->input([
                'query' => ['type' => 'string', 'maxLength' => 100],
                'type' => ['type' => 'string', 'enum' => ['plugin', 'theme']],
                'category' => ['type' => 'string', 'maxLength' => 50],
            ])
            ->permission(Permission::PLUGINS_MANAGE, Permission::THEMES_MANAGE)
            ->readOnly()
            ->handle(function (array $args, Context $context) {
                $store = self::store();
                $installer = app(StoreInstaller::class);

                try {
                    $packages = $store->packages();
                } catch (PackageException $e) {
                    throw new ToolError($e->getMessage());
                }

                $results = array_filter($packages, fn (RegistryPackage $p) => $context->user->can($p->type->permission())
                    && (! isset($args['type']) || $p->type->value === $args['type'])
                    && $p->matches($args['query'] ?? '')
                    && (! isset($args['category']) || in_array($args['category'], $p->categories(), true)));

                return [
                    'categories' => $store->categories(),
                    'packages' => array_values(array_map(fn (RegistryPackage $p) => array_filter([
                        'type' => $p->type->value,
                        'slug' => $p->slug,
                        'name' => $p->name(),
                        'description' => $p->description(),
                        'author' => $p->author(),
                        'categories' => $p->categories(),
                        'verified' => $p->verified(),
                        'latest_version' => $p->latest()->version,
                        'installable_version' => $p->latestCompatible()?->version,
                        'not_installable_because' => $p->latestCompatible() ? null : $p->latest()->incompatibility(),
                        'installed_version' => $installer->installed($p->type, $p->slug)?->version(),
                    ], fn ($v) => $v !== null), array_slice($results, 0, 50))),
                ];
            }));

        $registry->add(Tool::make('list_updates')
            ->title('List updates')
            ->description('Installed plugins and themes with a newer version in the store, and what changed.')
            ->permission(Permission::PLUGINS_MANAGE, Permission::THEMES_MANAGE)
            ->readOnly()
            ->handle(function (array $args, Context $context) {
                self::store();

                try {
                    $updates = app(Updates::class)->available();
                } catch (PackageException $e) {
                    throw new ToolError($e->getMessage());
                }

                return ['updates' => array_values(array_map(fn ($u) => [
                    'type' => $u['type']->value,
                    'slug' => $u['slug'],
                    'name' => $u['package']->name(),
                    'installed' => $u['installed']->version(),
                    'new' => $u['release']->version,
                    'changes' => array_map(fn ($r) => ['version' => $r->version, 'changelog' => $r->changelog()], $u['changes']),
                ], array_filter($updates, fn ($u) => $context->user->can($u['type']->permission()))))];
            }));

        $registry->add(Tool::make('request_from_store')
            ->title('Suggest installing or updating')
            ->description('Ask an administrator to install a plugin or theme from the store, or to update one. It appears under Store in the admin, with your reason; nothing is installed until they approve.')
            ->input([
                'type' => ['type' => 'string', 'enum' => ['plugin', 'theme']],
                'slug' => ['type' => 'string', 'maxLength' => 64],
                'action' => ['type' => 'string', 'enum' => ['install', 'update'], 'description' => 'Default: install.'],
                'reason' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Why, for the administrator.'],
            ], ['type', 'slug', 'reason'])
            ->permission(Permission::PLUGINS_MANAGE, Permission::THEMES_MANAGE)
            ->handle(function (array $args, Context $context) {
                $type = PackageType::from($args['type']);
                $action = $args['action'] ?? 'install';

                if ($context->user->cannot($type->permission())) {
                    throw ToolError::denied(__('admin.ai.errors.forbidden'));
                }

                $package = self::store()->find($type, $args['slug']) ?? throw new ToolError(__('admin.store.errors.not_in_registry', ['slug' => $args['slug']]));
                $installed = app(StoreInstaller::class)->installed($type, $package->slug);

                if ($action === 'install' && $installed) {
                    throw new ToolError(__('admin.store.errors.already_installed'));
                }

                if ($action === 'update' && ! $installed) {
                    throw new ToolError(__('admin.store.errors.not_installed', ['slug' => $package->slug]));
                }

                $request = StoreRequest::query()->pending()->firstOrNew(['type' => $type->value, 'slug' => $package->slug, 'action' => $action]);
                $request->fill(['reason' => $args['reason'], 'user_id' => $context->user->id, 'access_token_id' => $context->token?->id, 'status' => StoreRequest::PENDING])->save();
                $context->subject('store_request', $request->id);
                $context->proposed(__('admin.ai.store_requested'));

                return ['request_id' => $request->id, 'note' => __('admin.ai.store_requested')];
            }));
    }

    private static function store(): StoreRegistry
    {
        $store = app(StoreRegistry::class);

        if ($problem = $store->problem()) {
            throw new ToolError($problem);
        }

        return $store;
    }
}
