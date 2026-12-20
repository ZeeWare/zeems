<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Auth\Role;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * People and their roles. Passwords cannot be set or read through AI: a new
 * user gets a password shown once to the administrator in the admin.
 */
final class UserTools
{
    public static function register(Registry $registry): void
    {
        $roles = array_map(fn (Role $r) => $r->value, Role::cases());
        $roleHelp = implode(' ', array_map(fn (Role $r) => "{$r->value}: {$r->description()}", Role::cases()));

        $registry->add(Tool::make('list_users')
            ->title('List users')
            ->description('Everyone who can sign in to the admin, with their role.')
            ->permission(Permission::USERS_MANAGE)
            ->readOnly()
            ->handle(fn () => ['users' => User::query()->withCount('pages')->orderBy('name')->get()->map(fn (User $u) => self::item($u))->all()]));

        $registry->add(Tool::make('create_user')
            ->title('Add a user')
            ->description("Add a person who can sign in. Roles: {$roleHelp} They get a password from an administrator: none is made here.")
            ->input([
                'name' => ['type' => 'string', 'maxLength' => 255],
                'email' => ['type' => 'string', 'maxLength' => 255],
                'role' => ['type' => 'string', 'enum' => $roles],
            ], ['name', 'email', 'role'])
            ->permission(Permission::USERS_MANAGE)
            ->handle(function (array $args, Context $context) {
                $data = Validator::make($args, [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
                    'role' => ['required', new Enum(Role::class)],
                ])->validate();

                // A password nobody knows: an administrator sets one under Users.
                $user = User::create(['name' => $data['name'], 'email' => Str::lower($data['email']), 'role' => $data['role'], 'password' => Str::random(40)]);
                $context->subject('user', $user->id);

                return ['user' => self::item($user), 'note' => __('admin.ai.user_created', ['url' => route('admin.users.edit', $user)])];
            }));

        $registry->add(Tool::make('update_user')
            ->title('Change a user')
            ->description('Change a person\'s name, email or role. A smaller role takes effect at once: they are signed out.')
            ->input([
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string', 'maxLength' => 255],
                'email' => ['type' => 'string', 'maxLength' => 255],
                'role' => ['type' => 'string', 'enum' => $roles],
            ], ['id'])
            ->permission(Permission::USERS_MANAGE)
            ->handle(function (array $args, Context $context) {
                $user = User::query()->findOrFail($args['id']);
                $context->subject('user', $user->id);
                $data = Validator::make($args + ['name' => $user->name, 'email' => $user->email, 'role' => $user->role], [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
                    'role' => ['required', new Enum(Role::class)],
                ])->validate();

                if ($user->isLastAdmin() && $data['role'] !== Role::Admin->value) {
                    throw new ToolError(__('admin.users.last_admin'));
                }

                $user->update(['name' => $data['name'], 'email' => Str::lower($data['email']), 'role' => $data['role']]);

                if ($user->wasChanged('role')) {
                    self::signOut($user);
                }

                return ['user' => self::item($user)];
            }));

        $registry->add(Tool::make('delete_user')
            ->title('Remove a user')
            ->description('Remove a person. Their pages stay. Not yourself, and not the last administrator.')
            ->input(['id' => ['type' => 'integer']], ['id'])
            ->permission(Permission::USERS_MANAGE)
            ->destructive()
            ->handle(function (array $args, Context $context) {
                $user = User::query()->findOrFail($args['id']);
                $context->subject('user', $user->id);

                if ($user->is($context->user)) {
                    throw new ToolError(__('admin.users.not_yourself'));
                }

                if ($user->isLastAdmin()) {
                    throw new ToolError(__('admin.users.last_admin'));
                }

                self::signOut($user);
                $user->delete();

                return ['deleted' => true, 'name' => $user->name];
            }));
    }

    private static function item(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'pages' => $user->pages_count ?? $user->pages()->count(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }

    private static function signOut(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
