<?php

namespace App\Http\Controllers\Admin;

use App\Api\Api;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Setting;
use App\Support\Origins;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Settings → Headless API: on or off, keys, the front end's address, CORS and webhooks. */
class ApiController extends Controller
{
    public function show(): View
    {
        return view('admin.api', [
            'values' => [
                'enabled' => (bool) Setting::get('api.enabled', false),
                'public' => Api::isPublic(),
                'site_url' => Setting::get('api.site_url'),
                'origins' => implode("\n", Api::origins()),
                'webhooks' => implode("\n", Api::webhooks()),
            ],
            'serverEnabled' => (bool) config('zeems.api.enabled', true),
            'keys' => ApiKey::query()->with('creator')->latest()->get(),
            'secret' => Setting::get('api.webhook_secret'),
            'base' => rtrim((string) (Setting::get('site.url') ?: config('app.url')), '/').'/api/'.Api::VERSION,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_url' => ['nullable', 'url:http,https', 'max:255'],
            'origins' => ['nullable', 'string', 'max:5000'],
            'webhooks' => ['nullable', 'string', 'max:5000'],
        ]);

        $origins = $this->lines($data['origins'] ?? '');
        foreach ($origins as $origin) {
            if (Origins::normalize($origin) === null) {
                throw ValidationException::withMessages(['origins' => __('api.admin.bad_origin', ['origin' => $origin])]);
            }
        }

        $webhooks = $this->lines($data['webhooks'] ?? '');
        foreach ($webhooks as $url) {
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('~^https?://~i', $url)) {
                throw ValidationException::withMessages(['webhooks' => __('api.admin.bad_webhook', ['url' => $url])]);
            }
        }

        Setting::put([
            'api.enabled' => $request->boolean('enabled'),
            'api.public' => $request->boolean('public'),
            'api.site_url' => isset($data['site_url']) ? rtrim($data['site_url'], '/') : null,
            'api.origins' => array_values(array_unique(array_map(fn ($o) => Origins::normalize($o), $origins))),
            'api.webhooks' => array_values(array_unique($webhooks)),
        ]);

        // Webhooks are signed: make a secret the first time.
        if ($webhooks !== [] && ! Setting::get('api.webhook_secret')) {
            Setting::put(['api.webhook_secret' => Str::random(40)]);
        }

        return redirect()->route('admin.api.show')->with('status', __('api.admin.saved'));
    }

    public function storeKey(Request $request): RedirectResponse
    {
        $data = $request->validate(['key_name' => ['required', 'string', 'max:100']]);
        ['plain' => $plain] = ApiKey::issue($data['key_name'], $request->user());

        return redirect()->to(route('admin.api.show').'#keys')
            ->with('status', __('api.admin.key_created', ['name' => $data['key_name']]))
            ->with('new_key', $plain);
    }

    public function destroyKey(ApiKey $key): RedirectResponse
    {
        $key->delete();

        return redirect()->to(route('admin.api.show').'#keys')->with('status', __('api.admin.key_revoked', ['name' => $key->name]));
    }

    public function secret(): RedirectResponse
    {
        Setting::put(['api.webhook_secret' => Str::random(40)]);

        return redirect()->to(route('admin.api.show').'#webhooks')->with('status', __('api.admin.secret_changed'));
    }

    /** @return list<string> */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $text))));
    }
}
