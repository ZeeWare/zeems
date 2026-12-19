<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Role;
use App\Http\Controllers\Controller;
use App\Languages\Languages;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Administrators add people, choose their role and remove them. There is
 * always at least one administrator.
 */
class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()->withCount('pages')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', ['user' => new User(['role' => Role::Author->value])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', new Enum(Role::class)],
            'password' => ['nullable', 'string', Password::min(10)],
            'languages' => ['nullable', 'array'],
            'languages.*' => [Rule::in(array_keys(Languages::all()))],
        ]);

        // No password given: make one, and show it once.
        $generated = blank($data['password'] ?? null) ? self::generatePassword() : null;

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'role' => $data['role'],
            'password' => $generated ?? $data['password'],
            'languages' => self::languages($data),
        ]);

        return redirect()->route('admin.users.index')
            ->with('status', __('admin.users.created', ['name' => $user->name]))
            ->with('generated', $generated ? ['email' => $user->email, 'password' => $generated] : null);
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', new Enum(Role::class)],
            'password' => ['nullable', 'string', Password::min(10)],
            'languages' => ['nullable', 'array'],
            'languages.*' => [Rule::in(array_keys(Languages::all()))],
        ]);

        if ($user->isLastAdmin() && $data['role'] !== Role::Admin->value) {
            return back()->withInput()->withErrors(['role' => __('admin.users.last_admin')]);
        }

        $user->fill([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'role' => $data['role'],
            'languages' => self::languages($data),
        ]);

        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
        }

        $passwordChanged = $user->isDirty('password');
        $user->save();

        // A new password or a smaller role takes effect at once: sign the person out elsewhere.
        if ($passwordChanged || $user->wasChanged('role')) {
            $this->endSessions($user, $request);
        }

        return redirect()->route('admin.users.index')->with('status', __('admin.users.saved', ['name' => $user->name]));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['user' => __('admin.users.not_yourself')]);
        }

        if ($user->isLastAdmin()) {
            return back()->withErrors(['user' => __('admin.users.last_admin')]);
        }

        $this->endSessions($user, $request);
        $user->delete();

        return redirect()->route('admin.users.index')->with('status', __('admin.users.deleted', ['name' => $user->name]));
    }

    /** Sign a user out everywhere except in the current request. */
    private function endSessions(User $user, Request $request): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }
    }

    /** Easy to read out and type: four groups of letters and digits without look-alikes. */
    public static function generatePassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $groups = [];

        for ($g = 0; $g < 4; $g++) {
            $group = '';
            for ($i = 0; $i < 4; $i++) {
                $group .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $groups[] = $group;
        }

        return implode('-', $groups);
    }

    /** The languages chosen for the user; none or all of them means every language. */
    private static function languages(array $data): ?array
    {
        $languages = array_values(array_unique((array) ($data['languages'] ?? [])));

        return $languages === [] || count($languages) >= count(Languages::all()) ? null : $languages;
    }
}
