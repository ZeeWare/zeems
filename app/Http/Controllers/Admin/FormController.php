<?php

namespace App\Http\Controllers\Admin;

use App\Forms\FormInput;
use App\Http\Controllers\Controller;
use App\Models\Form;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Forms in the admin: their fields, where answers go and what visitors see. */
class FormController extends Controller
{
    public function index(): View
    {
        return view('admin.forms.index', [
            'forms' => Form::query()->withCount([
                'submissions',
                'submissions as unread_count' => fn ($q) => $q->whereNull('read_at'),
            ])->orderBy('name')->get(),
            'mailer' => config('mail.default'),
        ]);
    }

    public function create(): View
    {
        $form = new Form([
            'fields' => [
                ['key' => 'name', 'label' => __('forms.defaults.name'), 'type' => 'text', 'required' => true],
                ['key' => 'email', 'label' => __('forms.defaults.email'), 'type' => 'email', 'required' => true],
                ['key' => 'message', 'label' => __('forms.defaults.message'), 'type' => 'textarea', 'required' => true],
            ],
            'settings' => ['store' => true, 'notify' => request()->user()->email],
        ]);

        return $this->edit($form);
    }

    public function store(Request $request): RedirectResponse
    {
        $form = Form::create(FormInput::validate($request->all()));

        return redirect()->route('admin.forms.edit', $form)->with('status', __('forms.created', ['name' => $form->name]));
    }

    public function edit(Form $form): View
    {
        return view('admin.forms.form', [
            'form' => $form,
            'fields' => old('fields', $form->fields ?? []),
            'settings' => array_merge((array) ($form->settings ?? []), (array) old('settings', [])),
            'pages' => $form->exists ? $form->pages() : collect(),
            'receiver' => Form::receiverBase().'/zeems/forms/'.($form->handle ?: '…'),
        ]);
    }

    public function update(Request $request, Form $form): RedirectResponse
    {
        $data = FormInput::validate($request->all(), $form);
        $form->update($data);

        return redirect()->route('admin.forms.edit', $form)->with('status', __('forms.saved'));
    }

    public function destroy(Form $form): RedirectResponse
    {
        $form->delete();

        return redirect()->route('admin.forms.index')->with('status', __('forms.deleted', ['name' => $form->name]));
    }
}
