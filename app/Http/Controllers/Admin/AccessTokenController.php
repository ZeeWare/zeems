<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Personal access tokens for AI assistants, under My account. Everyone makes
 * their own; an assistant with the token has the same role as they do.
 */
class AccessTokenController extends Controller
{
    public const EXPIRY_DAYS = [30, 90, 365];

    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('zeems.mcp.enabled'), 404);

        $data = $request->validate([
            'token_name' => ['required', 'string', 'max:100'],
            'expires' => ['required', 'in:30,90,365,never'],
        ]);

        ['plain' => $plain] = AccessToken::issue(
            $request->user(),
            $data['token_name'],
            $data['expires'] === 'never' ? null : now()->addDays((int) $data['expires']),
        );

        return redirect()->to(route('admin.account.edit').'#ai')
            ->with('status', __('admin.ai.token_created', ['name' => $data['token_name']]))
            ->with('new_token', $plain);
    }

    public function destroy(Request $request, AccessToken $token): RedirectResponse
    {
        // Your own tokens, or anyone's for those who manage users.
        abort_unless($token->user_id === $request->user()->id || $request->user()->can('users.manage'), 403);
        $token->delete();

        return back()->with('status', __('admin.ai.token_revoked', ['name' => $token->name]));
    }
}
