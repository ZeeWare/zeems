@extends('admin.layout')

@section('title', $form->exists ? $form->name : __('forms.new'))

@section('content')
    <div class="page-head">
        <h1>{{ $form->exists ? $form->name : __('forms.new') }}</h1>
        @if ($form->exists)
            <a class="btn btn-secondary" href="{{ route('admin.forms.submissions.index', $form) }}">{{ __('forms.to_submissions') }}</a>
        @endif
    </div>

    <form method="post" action="{{ $form->exists ? route('admin.forms.update', $form) : route('admin.forms.store') }}" class="settings">
        @csrf
        @if ($form->exists) @method('put') @endif

        <section class="card">
            <h2>{{ __('forms.general') }}</h2>
            <div class="row">
                @include('install.partials.input', ['name' => 'name', 'label' => __('forms.name'), 'value' => $form->name, 'required' => true, 'hint' => __('forms.name_hint')])
                @include('install.partials.input', ['name' => 'handle', 'label' => __('forms.handle'), 'value' => $form->handle, 'hint' => __('forms.handle_hint')])
            </div>
            @if ($form->exists)
                <p class="hint">
                    @if ($pages->isEmpty())
                        {{ __('forms.used_nowhere') }}
                    @else
                        {{ __('forms.used_on') }}
                        @foreach ($pages as $page)
                            <a href="{{ route('admin.pages.edit', $page) }}">{{ $page->title }}</a>@if (! $loop->last), @endif
                        @endforeach
                    @endif
                </p>
            @endif
        </section>

        <section class="card">
            <h2>{{ __('forms.fields') }}</h2>
            @error('fields')<div class="alert alert-error">{{ $message }}</div>@enderror
            <div class="field-rows" data-field-rows>
                @foreach ($fields as $i => $field)
                    @include('admin.forms.field-row', ['i' => $i, 'field' => (array) $field])
                @endforeach
            </div>
            <template data-field-template>
                @include('admin.forms.field-row', ['i' => '__INDEX__', 'field' => []])
            </template>
            <button type="button" class="btn btn-secondary" data-field-add>+ {{ __('forms.add_field') }}</button>
        </section>

        <section class="card">
            <h2>{{ __('forms.after_heading') }}</h2>
            <div class="row">
                @include('install.partials.input', ['name' => 'settings[submit_label]', 'id' => 'submit_label', 'label' => __('forms.submit_label'), 'value' => $settings['submit_label'] ?? '', 'hint' => __('forms.submit_label_hint')])
                @include('install.partials.input', ['name' => 'settings[redirect_url]', 'id' => 'redirect_url', 'label' => __('forms.redirect_url'), 'value' => $settings['redirect_url'] ?? '', 'hint' => __('forms.redirect_url_hint')])
            </div>
            <div class="field">
                <label for="success_message">{{ __('forms.success_message') }}</label>
                <textarea id="success_message" name="settings[success_message]" rows="2" maxlength="500" placeholder="{{ __('front.forms.sent') }}">{{ $settings['success_message'] ?? '' }}</textarea>
            </div>
        </section>

        <section class="card">
            <h2>{{ __('forms.delivery_heading') }}</h2>
            @include('install.partials.input', ['name' => 'settings[notify]', 'id' => 'notify', 'label' => __('forms.notify'), 'value' => $settings['notify'] ?? '', 'hint' => __('forms.notify_hint')])
            @error('settings.notify')<div class="error">{{ $message }}</div>@enderror
            @include('install.partials.input', ['name' => 'settings[webhook_url]', 'id' => 'webhook_url', 'type' => 'url', 'label' => __('forms.webhook_url'), 'value' => $settings['webhook_url'] ?? '', 'hint' => __('forms.webhook_url_hint')])
            <label class="checkbox">
                <input type="hidden" name="settings[store]" value="0">
                <input type="checkbox" name="settings[store]" value="1" @checked(filter_var($settings['store'] ?? true, FILTER_VALIDATE_BOOL))>
                {{ __('forms.store') }}
            </label>
            <div class="row">
                @include('install.partials.input', ['name' => 'settings[retention_days]', 'id' => 'retention_days', 'type' => 'number', 'label' => __('forms.retention_days'), 'value' => $settings['retention_days'] ?? '', 'hint' => __('forms.retention_days_hint')])
            </div>
        </section>

        <section class="card">
            <h2>{{ __('forms.static_heading') }}</h2>
            <p class="hint">{{ __('forms.static_intro', ['url' => $receiver]) }}</p>
            @include('install.partials.input', ['name' => 'settings[action]', 'id' => 'action', 'type' => 'url', 'label' => __('forms.action'), 'value' => $settings['action'] ?? '', 'hint' => __('forms.action_hint')])
        </section>

        <div class="actions">
            <span></span>
            <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @if ($form->exists)
        <form method="post" action="{{ route('admin.forms.destroy', $form) }}" class="danger-zone"
              onsubmit="return confirm(@js(__('forms.confirm_delete', ['name' => $form->name])))">
            @csrf
            @method('delete')
            <button class="btn btn-danger" type="submit">{{ __('forms.delete') }}</button>
            <span class="hint">{{ __('forms.delete_hint') }}</span>
        </form>
    @endif

    <script>
        (function () {
            const rows = document.querySelector('[data-field-rows]');
            const template = document.querySelector('[data-field-template]');
            let next = rows.children.length;

            function sync(row) {
                const type = row.querySelector('[data-field-type]').value;
                row.querySelectorAll('[data-field-show]').forEach(function (el) { el.hidden = !el.dataset.fieldShow.split(' ').includes(type); });
                row.querySelectorAll('[data-field-hide]').forEach(function (el) { el.hidden = el.dataset.fieldHide.split(' ').includes(type); });
            }

            function slug(s) {
                return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').replace(/^[0-9_]+/, '').slice(0, 40);
            }

            document.querySelector('[data-field-add]').addEventListener('click', function () {
                rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', 'n' + next++));
                const row = rows.lastElementChild;
                sync(row);
                row.querySelector('[data-field-label]').focus();
            });

            rows.addEventListener('change', function (e) {
                if (e.target.matches('[data-field-type]')) sync(e.target.closest('[data-field-row]'));
            });

            rows.addEventListener('input', function (e) {
                const row = e.target.closest('[data-field-row]');
                const key = row.querySelector('[data-field-key]');
                if (e.target.matches('[data-field-label]') && !key.dataset.touched) key.value = slug(e.target.value);
                if (e.target === key) key.dataset.touched = '1';
            });

            rows.addEventListener('click', function (e) {
                const row = e.target.closest('[data-field-row]');
                if (e.target.matches('[data-field-remove]')) row.remove();
                if (e.target.matches('[data-field-up]') && row.previousElementSibling) row.previousElementSibling.before(row);
                if (e.target.matches('[data-field-down]') && row.nextElementSibling) row.nextElementSibling.after(row);
            });

            rows.querySelectorAll('[data-field-row]').forEach(sync);
        })();
    </script>
@endsection
