<?php

namespace App\Mcp\Tools;

use App\Auth\Permission;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Models\Redirect;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class RedirectTools
{
    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('list_redirects')
            ->title('List redirects')
            ->description('Redirects from old addresses, newest first, with how often they were followed. "automatic" ones were added when a page\'s address changed.')
            ->input(['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500]])
            ->permission(Permission::REDIRECTS_MANAGE)
            ->readOnly()
            ->handle(fn (array $args) => ['redirects' => Redirect::query()->orderByDesc('updated_at')->limit($args['limit'] ?? 100)->get()
                ->map(fn (Redirect $r) => self::item($r))->all()]));

        $registry->add(Tool::make('create_redirect')
            ->title('Add a redirect')
            ->description('Send visitors from an old path to a new path or address.')
            ->input([
                'from' => ['type' => 'string', 'maxLength' => 255, 'description' => 'The old path, e.g. "/old-page".'],
                'to' => ['type' => 'string', 'maxLength' => 255, 'description' => 'A path ("/new-page") or an https:// address.'],
                'status_code' => ['type' => 'integer', 'enum' => [301, 302, 307, 308], 'description' => 'Default 301 (permanent).'],
            ], ['from', 'to'])
            ->permission(Permission::REDIRECTS_MANAGE)
            ->handle(function (array $args, Context $context) {
                $data = Validator::make([
                    'from_path' => Redirect::normalize($args['from']),
                    'to_path' => $args['to'],
                    'status_code' => $args['status_code'] ?? 301,
                ], [
                    'from_path' => ['required', 'string', 'max:255', 'not_in:/', Rule::unique('redirects', 'from_path')],
                    'to_path' => ['required', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
                    'status_code' => ['required', Rule::in([301, 302, 307, 308])],
                ])->validate();

                $redirect = Redirect::create($data);
                $context->subject('redirect', $redirect->id);

                return ['redirect' => self::item($redirect)];
            }));

        $registry->add(Tool::make('delete_redirect')
            ->title('Delete a redirect')
            ->input(['id' => ['type' => 'integer']], ['id'])
            ->permission(Permission::REDIRECTS_MANAGE)
            ->destructive()
            ->handle(function (array $args, Context $context) {
                $redirect = Redirect::query()->findOrFail($args['id']);
                $context->subject('redirect', $redirect->id);
                $redirect->delete();

                return ['deleted' => true, 'from' => $redirect->from_path];
            }));
    }

    private static function item(Redirect $redirect): array
    {
        return [
            'id' => $redirect->id,
            'from' => $redirect->from_path,
            'to' => $redirect->to_path,
            'status_code' => $redirect->status_code,
            'automatic' => (bool) $redirect->automatic,
            'hits' => (int) $redirect->hits,
            'last_hit_at' => $redirect->last_hit_at?->toIso8601String(),
        ];
    }
}
