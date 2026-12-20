<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Packages\PackageException;
use App\Updates\CoreUpdates;
use App\Updates\Updater;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Updates of ZeeMS itself. Needs zeems.update. */
class UpdateController extends Controller
{
    public function index(CoreUpdates $updates, Updater $updater): View
    {
        $available = $blocked = null;
        $error = null;

        if ($updates->enabled()) {
            try {
                $available = $updates->available();
                $blocked = $updates->blocked();
            } catch (PackageException $e) {
                $error = $e->getMessage();
            }
        }

        if ($blocked && $available && version_compare($blocked['release']->version, $available['release']->version, '<=')) {
            $blocked = null;
        }

        return view('admin.updates', [
            'current' => $updates->current(),
            'method' => $updates->method(),
            'problem' => $updates->method() === 'none' ? null : $updates->feed()->problem(),
            'available' => $available,
            'blocked' => $blocked,
            'incompatible' => $available ? $updates->incompatiblePackages($available['release']->version) : [],
            'obstacles' => $available && $updates->method() === 'zip' ? $updater->obstacles() : [],
            'error' => $error ?? $updates->feed()->error(),
            'fetchedAt' => $updates->feed()->fetchedAt(),
            'auto' => $updates->autoEnabled(),
        ]);
    }

    public function refresh(CoreUpdates $updates): RedirectResponse
    {
        try {
            $updates->feed()->refresh();
        } catch (PackageException $e) {
            return back()->withErrors(['updates' => $e->getMessage()]);
        }

        return back()->with('status', __('admin.updates.refreshed'));
    }

    public function install(Request $request, CoreUpdates $updates, Updater $updater): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'string']]);

        try {
            $available = $updates->available();

            // Only the version the administrator saw and chose.
            if (! $available || $available['release']->version !== $data['version']) {
                throw new PackageException(__('admin.updates.errors.changed'));
            }

            $result = $updater->update($available['release']);
        } catch (PackageException $e) {
            return redirect()->route('admin.updates.index')->withErrors(['updates' => $e->getMessage()]);
        }

        return redirect()->route('admin.updates.index')
            ->with('status', __('admin.updates.updated', ['from' => $result['from'], 'to' => $result['to']]));
    }

    public function settings(Request $request): RedirectResponse
    {
        Setting::put(['updates.auto' => $request->boolean('auto')]);

        return back()->with('status', __('admin.updates.settings_saved'));
    }
}
