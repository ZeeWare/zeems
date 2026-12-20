<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Redirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RedirectController extends Controller
{
    public function index(): View
    {
        return view('admin.redirects', [
            'redirects' => Redirect::query()->orderByDesc('updated_at')->paginate(50),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['from_path' => Redirect::normalize((string) $request->input('from_path'))]);

        $data = $request->validate([
            'from_path' => ['required', 'string', 'max:255', 'not_in:/', Rule::unique('redirects', 'from_path')],
            'to_path' => ['required', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
            'status_code' => ['required', Rule::in([301, 302, 307, 308])],
        ]);

        Redirect::create($data);

        return redirect()->route('admin.redirects.index')->with('status', __('admin.redirects.saved'));
    }

    public function destroy(Redirect $redirect): RedirectResponse
    {
        $redirect->delete();

        return redirect()->route('admin.redirects.index')->with('status', __('admin.redirects.deleted'));
    }
}
