<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Everyone's own account: name, email, password and the admin's language. The role is set by an
 * administrator.
 */
class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('admin.account', [
            'user' => $user,
            'mcp' => (bool) config('zeems.mcp.enabled'),
            'tokens' => $user->accessTokens()->latest()->get(),
            'activity' => AiActivity::query()->where('user_id', $user->id)->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required_with:password', 'nullable', 'current_password'],
            'password' => ['nullable', 'string', 'confirmed', Password::min(10)],
            'locale' => ['nullable', Rule::in(array_keys(config('zeems.locales')))],
        ]);

        $user->fill(['name' => $data['name'], 'email' => Str::lower($data['email']), 'locale' => $data['locale'] ?? null]);

        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
            $user->setRememberToken(Str::random(60));
        }

        $passwordChanged = $user->isDirty('password');
        $user->save();

        if ($passwordChanged) {
            // Stay signed in here; other browsers are signed out (see AuthenticateSession).
            $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
        }

        return redirect()->route('admin.account.edit')->with('status', __($passwordChanged ? 'admin.account.password_changed' : 'admin.account.saved'));
    }
}
