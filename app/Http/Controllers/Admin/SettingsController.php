<?php

namespace App\Http\Controllers\Admin;

use App\Analytics\Ga4Client;
use App\Analytics\SearchConsoleClient;
use App\Analytics\ServiceAccount;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Seo\Analytics;
use App\Static\StaticSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'values' => [
                'site_name' => Setting::get('site.name', config('app.name')),
                'site_tagline' => Setting::get('site.tagline'),
                'site_mode' => Setting::get('site.mode', 'dynamic'),
                'static_url' => Setting::get('static.url'),
                'static_auto_build' => Setting::get('static.auto_build', true),
                'forms_endpoint' => Setting::get('forms.endpoint'),
                'ga4_measurement_id' => Setting::get('ga4.measurement_id'),
                'ga4_consent_mode' => Setting::get('ga4.consent_mode', true),
                'ga4_exclude_signed_in' => Setting::get('ga4.exclude_signed_in', true),
                'ga4_consent_text' => Setting::get('ga4.consent_text'),
                'ga4_property_id' => Setting::get('ga4.property_id'),
                'gsc_property' => Setting::get('gsc.property'),
                'seo_default_og_image' => Setting::get('seo.default_og_image'),
                'seo_discourage_indexing' => Setting::get('seo.discourage_indexing', false),
                'ai_review_published' => Setting::get('ai.review_published', true),
            ],
            'ga4Account' => Ga4Client::fromSettings()?->account->email,
            'ga4HasKey' => is_string(Setting::get('ga4.credentials')),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge([
            'ga4_measurement_id' => strtoupper(trim((string) $request->input('ga4_measurement_id'))) ?: null,
            // "properties/123456789" and "123456789" both work.
            'ga4_property_id' => preg_replace('~^properties/~', '', trim((string) $request->input('ga4_property_id'))) ?: null,
            'gsc_property' => SearchConsoleClient::normalizeProperty($request->input('gsc_property')),
        ]);

        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:120'],
            'site_tagline' => ['nullable', 'string', 'max:255'],
            'site_mode' => ['required', Rule::in(config('zeems.modes'))],
            'static_url' => ['nullable', 'url', 'max:255'],
            'forms_endpoint' => ['nullable', 'url:http,https', 'max:255'],
            'ga4_measurement_id' => ['nullable', 'regex:'.Analytics::MEASUREMENT_ID_PATTERN],
            'ga4_consent_text' => ['nullable', 'string', 'max:500'],
            'ga4_property_id' => ['nullable', 'regex:'.Ga4Client::PROPERTY_PATTERN],
            'gsc_property' => ['nullable', 'max:255', 'regex:'.SearchConsoleClient::PROPERTY_PATTERN],
            'ga4_credentials' => ['nullable', 'string', 'max:20000', function ($attribute, $value, $fail) {
                try {
                    ServiceAccount::fromJson($value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
            'seo_default_og_image' => ['nullable', 'url', 'max:255'],
        ]);

        Setting::put([
            'site.name' => $data['site_name'],
            'site.tagline' => $data['site_tagline'] ?? null,
            'site.mode' => $data['site_mode'],
            'static.url' => $data['static_url'] ?? null,
            'static.auto_build' => $request->boolean('static_auto_build'),
            'forms.endpoint' => isset($data['forms_endpoint']) ? rtrim($data['forms_endpoint'], '/') : null,
            'ga4.measurement_id' => $data['ga4_measurement_id'] ?? null,
            'ga4.consent_mode' => $request->boolean('ga4_consent_mode'),
            'ga4.exclude_signed_in' => $request->boolean('ga4_exclude_signed_in'),
            'ga4.consent_text' => $data['ga4_consent_text'] ?? null,
            'ga4.property_id' => $data['ga4_property_id'] ?? null,
            'gsc.property' => $data['gsc_property'] ?? null,
            'seo.default_og_image' => $data['seo_default_og_image'] ?? null,
            'seo.discourage_indexing' => $request->boolean('seo_discourage_indexing'),
            'ai.review_published' => $request->has('ai_review_published') ? $request->boolean('ai_review_published') : (bool) Setting::get('ai.review_published', true),
        ]);

        // The key is stored encrypted with APP_KEY and never shown again.
        if (! empty($data['ga4_credentials'])) {
            Setting::put(['ga4.credentials' => Crypt::encryptString(trim($data['ga4_credentials']))]);
        } elseif ($request->boolean('ga4_remove_credentials')) {
            Setting::put(['ga4.credentials' => null]);
        }

        // Name, analytics and SEO settings all show on every page.
        StaticSite::contentChanged();

        return redirect()->route('admin.settings.edit')->with('status', __('admin.settings.saved'));
    }
}
