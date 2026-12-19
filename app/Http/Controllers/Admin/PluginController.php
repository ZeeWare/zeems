<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Packages\PackageException;
use App\Plugins\PluginException;
use App\Plugins\PluginInstaller;
use App\Plugins\PluginManager;
use App\Plugins\PluginManifest;
use App\Store\Registry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Plugins: list, upload a zip, enable, disable, settings and delete.
 */
class PluginController extends Controller
{
    public function __construct(private readonly PluginManager $plugins) {}

    public function index(): View
    {
        return view('admin.plugins.index', [
            'plugins' => $this->plugins->all(),
            'enabled' => $this->plugins->enabled(),
            'pluginErrors' => $this->plugins->errors(),
            'safeMode' => $this->plugins->safeMode(),
            'uploads' => config('zeems.plugins.uploads') && class_exists(\ZipArchive::class),
            'writable' => is_writable($this->plugins->directory()) || (! is_dir($this->plugins->directory()) && is_writable(dirname($this->plugins->directory()))),
            'directory' => $this->plugins->directory(),
            'store' => app(Registry::class)->problem() === null,
        ]);
    }

    public function upload(Request $request, PluginInstaller $installer): RedirectResponse
    {
        abort_unless(config('zeems.plugins.uploads'), 403);

        $request->validate([
            'plugin' => ['required', 'file', 'mimes:zip', 'max:'.config('zeems.plugins.max_upload_kb')],
        ]);

        try {
            ['manifest' => $manifest, 'updated' => $updated] = $installer->install($request->file('plugin')->getRealPath());

            // An enabled plugin that was updated may have new migrations.
            if ($updated !== null && $this->plugins->isEnabled($manifest->slug)) {
                $this->plugins->enable($manifest->slug);
            }
        } catch (PackageException $e) {
            return back()->withErrors(['plugin' => $e->getMessage()]);
        }

        return redirect()->route('admin.plugins.index')->with('status', $updated !== null
            ? __('admin.plugins.updated', ['name' => $manifest->name(), 'from' => $updated, 'to' => $manifest->version()])
            : __('admin.plugins.installed', ['name' => $manifest->name()]));
    }

    public function enable(string $plugin): RedirectResponse
    {
        $manifest = $this->manifest($plugin);

        try {
            $this->plugins->enable($plugin);
        } catch (PluginException $e) {
            return back()->withErrors(['plugin' => $e->getMessage()]);
        }

        return redirect()->route('admin.plugins.index')->with('status', __('admin.plugins.enabled', ['name' => $manifest->name()]));
    }

    public function disable(string $plugin): RedirectResponse
    {
        $name = $this->plugins->find($plugin)?->name() ?? $plugin;
        $this->plugins->disable($plugin);

        return redirect()->route('admin.plugins.index')->with('status', __('admin.plugins.disabled', ['name' => $name]));
    }

    public function settings(string $plugin): View
    {
        $manifest = $this->manifest($plugin);
        abort_if($manifest->settings() === [], 404);

        return view('admin.plugins.settings', [
            'manifest' => $manifest,
            'values' => collect($manifest->settings())->mapWithKeys(fn ($field) => [
                $field['key'] => $field['type'] === 'password' ? null : $this->plugins->setting($plugin, $field['key']),
            ])->all(),
            'stored' => collect($manifest->settings())->where('type', 'password')
                ->filter(fn ($field) => filled($this->plugins->setting($plugin, $field['key'])))->pluck('key')->all(),
        ]);
    }

    public function saveSettings(Request $request, string $plugin): RedirectResponse
    {
        $manifest = $this->manifest($plugin);
        $rules = [];

        foreach ($manifest->settings() as $field) {
            $rules[$field['key']] = match ($field['type']) {
                'checkbox' => ['boolean'],
                'number' => ['nullable', 'numeric'],
                'url' => ['nullable', 'url:http,https', 'max:2000'],
                'email' => ['nullable', 'email', 'max:255'],
                'select' => ['nullable', 'in:'.implode(',', array_keys($field['options']))],
                'textarea' => ['nullable', 'string', 'max:20000'],
                default => ['nullable', 'string', 'max:2000'],
            };
        }

        $data = $request->validate($rules, [], collect($manifest->settings())->pluck('label', 'key')->all());
        $this->plugins->saveSettings($manifest, $data);

        return redirect()->route('admin.plugins.settings', $plugin)->with('status', __('admin.plugins.settings_saved', ['name' => $manifest->name()]));
    }

    public function destroy(string $plugin): RedirectResponse
    {
        $name = $this->plugins->find($plugin)?->name() ?? $plugin;

        try {
            $this->plugins->delete($plugin);
        } catch (PluginException $e) {
            return back()->withErrors(['plugin' => $e->getMessage()]);
        }

        return redirect()->route('admin.plugins.index')->with('status', __('admin.plugins.deleted', ['name' => $name]));
    }

    private function manifest(string $slug): PluginManifest
    {
        return $this->plugins->find($slug) ?? abort(404);
    }
}
