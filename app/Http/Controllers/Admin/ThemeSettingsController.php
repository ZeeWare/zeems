<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Theme\Fonts;
use App\Theme\ThemeManager;
use App\Theme\ThemeSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Themes → Customize: the site's logo and icon, and the colors, fonts and
 * other settings a theme offers in its theme.json, with a live preview.
 */
class ThemeSettingsController extends Controller
{
    public function __construct(
        private readonly ThemeManager $themes,
        private readonly ThemeSettings $settings,
    ) {}

    public function edit(Request $request, string $theme): View|RedirectResponse
    {
        $manifest = $this->themes->find($theme) ?? abort(404);

        if ($reason = $manifest->incompatibility()) {
            return redirect()->route('admin.themes.index')->withErrors(['theme' => $reason]);
        }

        // A theme that is not active is shown to this administrator only, so
        // the preview beside the form shows the theme being customized.
        $active = $theme === $this->themes->activeSetting();
        if ($active) {
            $request->session()->forget(ThemeManager::PREVIEW_SESSION_KEY);
        } else {
            $request->session()->put(ThemeManager::PREVIEW_SESSION_KEY, $theme);
        }

        $fields = $this->settings->fields($theme);

        return view('admin.themes.customize', [
            'manifest' => $manifest,
            'active' => $active,
            'groups' => collect($fields)->groupBy(fn ($field) => $field['group'] ?: __('admin.theme_settings.general'))->all(),
            'fieldLabels' => collect($fields)->pluck('label', 'key')->all(),
            'values' => $this->settings->values($theme),
            'fonts' => Fonts::choices($manifest),
            'logo' => Setting::get('site.logo'),
            'icon' => Setting::get('site.icon'),
            'preview' => $this->settings->previewData($theme),
        ]);
    }

    public function update(Request $request, string $theme): RedirectResponse
    {
        $manifest = $this->themes->find($theme) ?? abort(404);

        $data = $request->validate($this->settings->rules($theme) + [
            'site_logo' => ['nullable', 'string', 'max:255', $this->settings->imageRule()],
            'site_icon' => ['nullable', 'string', 'max:255', $this->settings->imageRule()],
        ], [], collect($this->settings->fields($theme))->pluck('label', 'key')->all() + [
            'site_logo' => __('admin.theme_settings.logo'),
            'site_icon' => __('admin.theme_settings.icon'),
        ]);

        Setting::put([
            'site.logo' => filled($data['site_logo'] ?? null) ? ThemeSettings::relative($data['site_logo']) : null,
            'site.icon' => filled($data['site_icon'] ?? null) ? ThemeSettings::relative($data['site_icon']) : null,
        ]);
        $this->settings->save($theme, $data);

        return redirect()->route('admin.themes.customize', $theme)
            ->with('status', __('admin.theme_settings.saved', ['name' => $manifest->name()]));
    }

    /** Go back to the theme's own colors and fonts. The logo and icon stay. */
    public function reset(string $theme): RedirectResponse
    {
        $manifest = $this->themes->find($theme) ?? abort(404);
        $this->settings->reset($theme);

        return redirect()->route('admin.themes.customize', $theme)
            ->with('status', __('admin.theme_settings.was_reset', ['name' => $manifest->name()]));
    }
}
