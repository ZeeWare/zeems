<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Packages\PackageException;
use App\Store\Registry;
use App\Theme\ThemeInstaller;
use App\Theme\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Themes: list, upload a zip, preview, activate and delete.
 */
class ThemeController extends Controller
{
    public function __construct(private readonly ThemeManager $themes) {}

    public function index(Registry $registry): View
    {
        $directory = $this->themes->directory();

        return view('admin.themes.index', [
            'themes' => $this->themes->all(),
            'active' => $this->themes->activeSetting(),
            'previewing' => $this->themes->previewing(),
            'uploads' => config('zeems.themes.uploads') && class_exists(\ZipArchive::class),
            'writable' => is_writable($directory),
            'directory' => $directory,
            'store' => $registry->problem() === null,
        ]);
    }

    public function upload(Request $request, ThemeInstaller $installer): RedirectResponse
    {
        abort_unless(config('zeems.themes.uploads'), 403);

        $request->validate([
            'theme' => ['required', 'file', 'mimes:zip', 'max:'.config('zeems.plugins.max_upload_kb')],
        ]);

        try {
            ['manifest' => $manifest, 'updated' => $updated] = $installer->install($request->file('theme')->getRealPath());
        } catch (PackageException $e) {
            return back()->withErrors(['theme' => $e->getMessage()]);
        }

        return redirect()->route('admin.themes.index')->with('status', $updated !== null
            ? __('admin.themes.updated', ['name' => $manifest->name(), 'from' => $updated, 'to' => $manifest->version()])
            : __('admin.themes.installed', ['name' => $manifest->name()]));
    }

    public function activate(Request $request, string $theme): RedirectResponse
    {
        try {
            $this->themes->use($theme);
        } catch (PackageException $e) {
            return back()->withErrors(['theme' => $e->getMessage()]);
        }

        $request->session()->forget(ThemeManager::PREVIEW_SESSION_KEY);

        return redirect()->route('admin.themes.index')->with('status', __('admin.themes.activated', ['name' => $this->themes->find($theme)?->name() ?? $theme]));
    }

    /** Show the site with this theme to the current user only. */
    public function preview(Request $request, string $theme): RedirectResponse
    {
        $manifest = $this->themes->find($theme) ?? abort(404);

        if ($reason = $manifest->incompatibility()) {
            return back()->withErrors(['theme' => $reason]);
        }

        $request->session()->put(ThemeManager::PREVIEW_SESSION_KEY, $theme);

        return redirect()->to(url('/'));
    }

    public function stopPreview(Request $request): RedirectResponse
    {
        $request->session()->forget(ThemeManager::PREVIEW_SESSION_KEY);

        return redirect()->route('admin.themes.index');
    }

    public function destroy(Request $request, string $theme): RedirectResponse
    {
        $name = $this->themes->find($theme)?->name() ?? $theme;

        try {
            $this->themes->delete($theme);
        } catch (PackageException $e) {
            return back()->withErrors(['theme' => $e->getMessage()]);
        }

        if ($request->session()->get(ThemeManager::PREVIEW_SESSION_KEY) === $theme) {
            $request->session()->forget(ThemeManager::PREVIEW_SESSION_KEY);
        }

        return redirect()->route('admin.themes.index')->with('status', __('admin.themes.deleted', ['name' => $name]));
    }
}
