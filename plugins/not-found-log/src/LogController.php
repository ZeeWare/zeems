<?php

namespace ZeemsPlugins\NotFoundLog;

use App\Http\Controllers\Controller;
use App\Models\Redirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LogController extends Controller
{
    public function index(): View
    {
        return view('not-found-log::index', [
            'rows' => DB::table(Plugin::TABLE)->orderByDesc('hits')->orderByDesc('last_seen_at')->paginate(50),
            'redirected' => Redirect::query()->pluck('to_path', 'from_path'),
        ]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        $request->merge(['from_path' => Redirect::normalize((string) $request->input('from_path'))]);

        $data = $request->validate([
            'from_path' => ['required', 'string', 'max:255', 'not_in:/', Rule::unique('redirects', 'from_path')],
            'to_path' => ['required', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
        ], [], ['to_path' => __('not-found-log::log.to')]);

        Redirect::create($data + ['status_code' => 301]);
        DB::table(Plugin::TABLE)->where('path', $data['from_path'])->delete();

        return redirect()->route('admin.plugin.not-found-log.index')
            ->with('status', __('not-found-log::log.redirected', ['from' => $data['from_path'], 'to' => $data['to_path']]));
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::table(Plugin::TABLE)->where('id', $id)->delete();

        return redirect()->route('admin.plugin.not-found-log.index');
    }

    public function clear(): RedirectResponse
    {
        DB::table(Plugin::TABLE)->delete();

        return redirect()->route('admin.plugin.not-found-log.index')->with('status', __('not-found-log::log.cleared'));
    }
}
