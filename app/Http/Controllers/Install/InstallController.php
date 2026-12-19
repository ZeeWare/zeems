<?php

namespace App\Http\Controllers\Install;

use App\Http\Controllers\Controller;
use App\Installer\DatabaseSettings;
use App\Installer\Installer;
use App\Installer\Requirements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

/**
 * The installation wizard: welcome → requirements → database → site → admin → install.
 * Answers are kept in the session until the last step.
 */
class InstallController extends Controller
{
    /** The steps in order, with the session key each one fills in. */
    public const STEPS = [
        'welcome' => 'install.locale',
        'requirements' => 'install.requirements',
        'database' => 'install.database',
        'site' => 'install.site',
        'admin' => 'install.admin',
        'review' => null,
    ];

    public function welcome(): View
    {
        return $this->step('welcome', ['locales' => config('zeems.locales')]);
    }

    public function storeWelcome(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::in(array_keys(config('zeems.locales')))]]);
        $request->session()->put('install.locale', $data['locale']);

        return redirect()->route('install.requirements');
    }

    public function requirements(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'requirements')) {
            return $redirect;
        }

        $requirements = new Requirements(config('zeems.env_path'));

        return $this->step('requirements', [
            'checks' => $requirements->check(),
            'passes' => $requirements->passes(),
        ]);
    }

    public function storeRequirements(Request $request): RedirectResponse
    {
        if (! (new Requirements(config('zeems.env_path')))->passes()) {
            return redirect()->route('install.requirements');
        }

        $request->session()->put('install.requirements', true);

        return redirect()->route('install.database');
    }

    public function database(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'database')) {
            return $redirect;
        }

        $saved = $request->session()->get('install.database', []);
        unset($saved['password']);

        return $this->step('database', [
            'drivers' => config('zeems.database_drivers'),
            'values' => $saved + [
                'driver' => 'mariadb',
                'host' => '127.0.0.1',
                'port' => 3306,
                'database' => 'zeems',
                'username' => '',
                'prefix' => '',
            ],
            'sqlitePath' => database_path('database.sqlite'),
        ]);
    }

    public function storeDatabase(Request $request): RedirectResponse
    {
        $server = fn () => $request->input('driver') !== 'sqlite';

        $data = $request->validate([
            'driver' => ['required', Rule::in(array_keys(config('zeems.database_drivers')))],
            'host' => [Rule::requiredIf($server), 'nullable', 'string', 'max:255'],
            'port' => [Rule::requiredIf($server), 'nullable', 'integer', 'between:1,65535'],
            'database' => [Rule::requiredIf($server), 'nullable', 'string', 'max:255'],
            'username' => [Rule::requiredIf($server), 'nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'prefix' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_]*$/'],
        ]);

        $settings = DatabaseSettings::fromArray($data);

        if ($error = $settings->test()) {
            return back()->withInput($request->except('password'))
                ->withErrors(['connection' => __('installer.database.failed', ['error' => $error])]);
        }

        $request->session()->put('install.database', $settings->toArray());

        return redirect()->route('install.site');
    }

    public function site(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'site')) {
            return $redirect;
        }

        $locale = $request->session()->get('install.locale', 'en');

        return $this->step('site', [
            'locales' => config('zeems.locales'),
            'timezones' => timezone_identifiers_list(),
            'values' => $request->session()->get('install.site', []) + [
                'name' => 'ZeeMS',
                'url' => $request->root(),
                'locale' => $locale,
                'timezone' => $locale === 'sv' ? 'Europe/Stockholm' : 'UTC',
                'mode' => 'dynamic',
            ],
        ]);
    }

    public function storeSite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url', 'max:255'],
            'locale' => ['required', Rule::in(array_keys(config('zeems.locales')))],
            'timezone' => ['required', 'timezone'],
            'mode' => ['required', Rule::in(config('zeems.modes'))],
        ]);

        $request->session()->put('install.site', $data);

        return redirect()->route('install.admin');
    }

    public function admin(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'admin')) {
            return $redirect;
        }

        $saved = $request->session()->get('install.admin', []);
        unset($saved['password']);

        return $this->step('admin', ['values' => $saved + ['name' => '', 'email' => '']]);
    }

    public function storeAdmin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);

        $request->session()->put('install.admin', [
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        return redirect()->route('install.review');
    }

    public function review(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'review')) {
            return $redirect;
        }

        return $this->step('review', [
            'database' => $request->session()->get('install.database'),
            'site' => $request->session()->get('install.site'),
            'admin' => $request->session()->get('install.admin'),
            'drivers' => config('zeems.database_drivers'),
            'locales' => config('zeems.locales'),
        ]);
    }

    public function install(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'review')) {
            return $redirect;
        }

        $session = $request->session();

        try {
            $user = Installer::fromConfig()->install(
                DatabaseSettings::fromArray($session->get('install.database')),
                $session->get('install.site'),
                $session->get('install.admin'),
            );
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('install.review')
                ->withErrors(['install' => __('installer.review.failed', ['error' => $e->getMessage()])]);
        }

        $site = $session->get('install.site');
        $session->forget('install');
        Auth::login($user);
        $session->regenerate();

        return view('install.done', [
            'step' => 'done',
            'steps' => array_keys(self::STEPS),
            'site' => $site,
        ]);
    }

    private function step(string $step, array $data = []): View
    {
        return view("install.$step", $data + [
            'step' => $step,
            'steps' => array_keys(self::STEPS),
        ]);
    }

    /**
     * Send the visitor back to the first step they have not completed yet.
     */
    private function guard(Request $request, string $step): ?RedirectResponse
    {
        foreach (self::STEPS as $name => $key) {
            if ($name === $step) {
                return null;
            }

            if ($key && ! $request->session()->has($key)) {
                return redirect()->route("install.$name");
            }
        }

        return null;
    }
}
