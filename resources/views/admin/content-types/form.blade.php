@extends('admin.layout')

@section('title', $contentType->exists ? $contentType->name_plural : __('admin.content.new'))

@section('content')
    <div class="page-head">
        <h1>{{ $contentType->exists ? $contentType->name_plural : __('admin.content.new') }}</h1>
        @if ($contentType->exists)
            <a class="btn btn-secondary" href="{{ route('admin.entries.index', $contentType) }}">{{ __('admin.content.to_entries', ['name' => $contentType->name_plural]) }}</a>
        @endif
    </div>

    @if ($contentType->isLocked())
        <div class="alert alert-info">
            {{ __('admin.content.locked', ['source' => \App\Content\CodeTypes::describe($contentType->source)]) }}
            <form method="post" action="{{ route('admin.content-types.detach', $contentType) }}" class="inline-form"
                  onsubmit="return confirm(@js(__('admin.content.confirm_detach')))">
                @csrf
                <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.content.detach') }}</button>
            </form>
        </div>
    @endif

    <form method="post" action="{{ $contentType->exists ? route('admin.content-types.update', $contentType) : route('admin.content-types.store') }}" class="settings" id="type-form">
        @csrf
        @if ($contentType->exists) @method('put') @endif

        <section class="card">
            <h2>{{ __('admin.content.general') }}</h2>
            <div class="row">
                @include('install.partials.input', ['name' => 'name', 'label' => __('admin.content.name'), 'value' => $contentType->name, 'required' => true, 'hint' => __('admin.content.name_hint')])
                @include('install.partials.input', ['name' => 'name_plural', 'label' => __('admin.content.name_plural'), 'value' => $contentType->name_plural, 'required' => true, 'hint' => __('admin.content.name_plural_hint')])
            </div>
            <div class="row">
                <div class="field">
                    <label for="prefix">{{ __('admin.pages.address') }}</label>
                    <div class="input-prefix">
                        <span>{{ rtrim(url('/'), '/') }}/</span>
                        <input id="prefix" name="prefix" type="text" value="{{ old('prefix', $contentType->prefix) }}" required @error('prefix') aria-invalid="true" @enderror>
                    </div>
                    @error('prefix')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.content.prefix_hint') }}</div>@enderror
                </div>
                @if ($contentType->exists)
                    <div class="field">
                        <label>{{ __('admin.content.handle') }}</label>
                        <p class="mono" style="margin:.5rem 0">{{ $contentType->handle }}</p>
                        <div class="hint">{{ __('admin.content.handle_fixed', ['handle' => $contentType->handle]) }}</div>
                    </div>
                @else
                    @include('install.partials.input', ['name' => 'handle', 'label' => __('admin.content.handle'), 'value' => $contentType->handle, 'required' => true, 'hint' => __('admin.content.handle_hint')])
                @endif
            </div>
        </section>

        @if (\App\Languages\Languages::isMultilingual())
            <section class="card">
                <h2>{{ __('admin.languages.heading') }}</h2>
                <p class="hint">{{ __('admin.content.languages_hint') }}</p>
                @foreach (\App\Languages\Languages::all() as $code => $language)
                    @continue($language->isDefault)
                    @php($own = (array) (((array) $contentType->languages)[$code] ?? []))
                    <h3 class="subhead">{{ $language->name }}</h3>
                    <div class="row-3">
                        <div class="field">
                            <label for="lang-{{ $code }}-prefix">{{ __('admin.pages.address') }}</label>
                            <div class="input-prefix">
                                <span>/{{ $language->prefix }}/</span>
                                <input id="lang-{{ $code }}-prefix" name="languages[{{ $code }}][prefix]" type="text" value="{{ old("languages.$code.prefix", $own['prefix'] ?? '') }}" placeholder="{{ $contentType->prefix }}">
                            </div>
                            @error("languages.$code.prefix")<div class="error">{{ $message }}</div>@enderror
                        </div>
                        <div class="field">
                            <label for="lang-{{ $code }}-name">{{ __('admin.content.name') }}</label>
                            <input id="lang-{{ $code }}-name" name="languages[{{ $code }}][name]" type="text" value="{{ old("languages.$code.name", $own['name'] ?? '') }}" placeholder="{{ $contentType->name }}">
                        </div>
                        <div class="field">
                            <label for="lang-{{ $code }}-plural">{{ __('admin.content.name_plural') }}</label>
                            <input id="lang-{{ $code }}-plural" name="languages[{{ $code }}][name_plural]" type="text" value="{{ old("languages.$code.name_plural", $own['name_plural'] ?? '') }}" placeholder="{{ $contentType->name_plural }}">
                        </div>
                    </div>
                    @if ($contentType->exists && $contentType->fieldList(\App\Languages\Languages::defaultCode()) !== [])
                        <details class="field-translations">
                            <summary>{{ __('admin.content.field_translations', ['language' => $language->name]) }}</summary>
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>{{ __('admin.content.field_label') }}</th>
                                        <th>{{ __('admin.content.field_segment') }}</th>
                                        <th>{{ __('admin.content.field_options') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($contentType->fieldList(\App\Languages\Languages::defaultCode()) as $field)
                                        @php($ownField = (array) ($own['fields'][$field->key] ?? []))
                                        <tr>
                                            <td><input type="text" name="languages[{{ $code }}][fields][{{ $field->key }}][label]" value="{{ $ownField['label'] ?? '' }}" placeholder="{{ $field->label }}" aria-label="{{ $field->label }}"></td>
                                            <td>
                                                @if ($field->segment !== null)
                                                    <input type="text" name="languages[{{ $code }}][fields][{{ $field->key }}][segment]" value="{{ $ownField['segment'] ?? '' }}" placeholder="{{ $field->segment }}" aria-label="{{ __('admin.content.field_segment') }}: {{ $field->label }}">
                                                    @error("languages.$code.fields.{$field->key}.segment")<div class="error">{{ $message }}</div>@enderror
                                                @endif
                                            </td>
                                            <td>
                                                @if ($field->type === 'select')
                                                    <textarea name="languages[{{ $code }}][fields][{{ $field->key }}][options]" rows="{{ min(6, count($field->options)) }}" class="mono" placeholder="{{ \App\Content\ContentTypeInput::optionsText($field->options) }}" aria-label="{{ __('admin.content.field_options') }}: {{ $field->label }}">{{ \App\Content\ContentTypeInput::optionsText((array) ($ownField['options'] ?? [])) }}</textarea>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="hint">{{ __('admin.content.field_translations_hint') }}</p>
                        </details>
                    @endif
                @endforeach
            </section>
        @endif

        <fieldset class="plain-fieldset" @disabled($contentType->isLocked())>
        <section class="card" data-fields>
            <h2>{{ __('admin.content.fields') }}</h2>
            <p class="hint">{{ __('admin.content.fields_hint') }}</p>
            @error('fields')<div class="alert alert-error">{{ $message }}</div>@enderror

            <div class="field-rows" data-field-rows>
                @foreach ($fields as $i => $field)
                    @include('admin.content-types.field-row', ['i' => $i, 'field' => $field])
                @endforeach
            </div>
            <template data-field-template>
                @include('admin.content-types.field-row', ['i' => '__INDEX__', 'field' => []])
            </template>
            <button type="button" class="btn btn-secondary" data-field-add>+ {{ __('admin.content.add_field') }}</button>
        </section>

        <section class="card">
            <h2>{{ __('admin.content.site_heading') }}</h2>
            <label class="checkbox">
                <input type="hidden" name="settings[blocks]" value="0">
                <input type="checkbox" name="settings[blocks]" value="1" @checked(old('settings.blocks', $settings['blocks']))>
                {{ __('admin.content.has_blocks') }}
            </label>
            <label class="checkbox">
                <input type="hidden" name="settings[archive]" value="0">
                <input type="checkbox" name="settings[archive]" value="1" @checked(old('settings.archive', $settings['archive']))>
                {{ __('admin.content.has_archive') }}
            </label>
            <label class="checkbox">
                <input type="hidden" name="settings[feed]" value="0">
                <input type="checkbox" name="settings[feed]" value="1" @checked(old('settings.feed', $settings['feed']))>
                {{ __('admin.content.has_feed', ['url' => url(($contentType->prefix ?: 'prefix').'/feed.xml')]) }}
            </label>
            @if (\App\Languages\Languages::isMultilingual())
                <label class="checkbox">
                    <input type="hidden" name="settings[translatable]" value="1">
                    <input type="checkbox" name="settings[translatable]" value="0" @checked(! filter_var(old('settings.translatable', $settings['translatable']), FILTER_VALIDATE_BOOL))>
                    {{ __('admin.content.not_translatable') }}
                </label>
                <p class="hint">{{ __('admin.content.not_translatable_hint') }}</p>
            @endif
            <div class="row">
                <div class="field">
                    <label for="sort_by">{{ __('admin.content.sort_by') }}</label>
                    <select id="sort_by" name="settings[sort_by]">
                        <option value="published_at" @selected(old('settings.sort_by', $settings['sort_by']) === 'published_at')>{{ __('admin.pages.published_at') }}</option>
                        <option value="title" @selected(old('settings.sort_by', $settings['sort_by']) === 'title')>{{ __('admin.pages.title') }}</option>
                        @foreach ($fields as $field)
                            @if (filled($field['key'] ?? null) && in_array($field['type'] ?? 'text', ['text', 'number', 'date', 'datetime', 'select'], true))
                                <option value="{{ $field['key'] }}" @selected(old('settings.sort_by', $settings['sort_by']) === $field['key'])>{{ $field['label'] ?? $field['key'] }}</option>
                            @endif
                        @endforeach
                    </select>
                    <div class="hint">{{ __('admin.content.sort_hint') }}</div>
                </div>
                <div class="field">
                    <label for="sort_direction">{{ __('admin.content.sort_direction') }}</label>
                    <select id="sort_direction" name="settings[sort_direction]">
                        <option value="desc" @selected(old('settings.sort_direction', $settings['sort_direction']) === 'desc')>{{ __('admin.content.desc') }}</option>
                        <option value="asc" @selected(old('settings.sort_direction', $settings['sort_direction']) === 'asc')>{{ __('admin.content.asc') }}</option>
                    </select>
                </div>
            </div>
            <label class="checkbox">
                <input type="hidden" name="settings[hide_past]" value="0">
                <input type="checkbox" name="settings[hide_past]" value="1" @checked(old('settings.hide_past', $settings['hide_past']))>
                {{ __('admin.content.hide_past') }}
            </label>
            <div class="row">
                @include('install.partials.input', ['name' => 'settings[per_page]', 'id' => 'per_page', 'type' => 'number', 'label' => __('admin.content.per_page'), 'value' => $settings['per_page']])
                <div class="field">
                    <label for="schema_type">{{ __('admin.content.schema_type') }}</label>
                    <select id="schema_type" name="settings[schema_type]">
                        <option value="">{{ __('admin.content.schema_none') }}</option>
                        @foreach (\App\Models\ContentType::SCHEMA_TYPES as $schema)
                            <option value="{{ $schema }}" @selected(old('settings.schema_type', $settings['schema_type']) === $schema)>{{ $schema }}</option>
                        @endforeach
                    </select>
                    <div class="hint">{{ __('admin.content.schema_hint') }}</div>
                </div>
            </div>
        </section>

        </fieldset>

        <div class="actions">
            <span></span>
            <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @if ($contentType->exists)
        <form method="post" action="{{ route('admin.content-types.destroy', $contentType) }}" class="danger-zone"
              onsubmit="return confirm(@js(__('admin.content.confirm_delete', ['name' => $contentType->name_plural])))">
            @csrf
            @method('delete')
            <button class="btn btn-danger" type="submit">{{ __('admin.content.delete') }}</button>
            <span class="hint">{{ __('admin.content.delete_hint') }}</span>
        </form>
    @endif

    <script>
        (function () {
            const rows = document.querySelector('[data-field-rows]');
            const template = document.querySelector('[data-field-template]');
            let next = rows.children.length;

            function sync(row) {
                const type = row.querySelector('[data-field-type]').value;
                row.querySelector('[data-field-options]').hidden = type !== 'select';
                row.querySelectorAll('[data-field-show]').forEach(function (el) {
                    el.hidden = !el.dataset.fieldShow.split(' ').includes(type);
                });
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

            // A new field's key follows its label until the key is edited.
            rows.addEventListener('input', function (e) {
                const row = e.target.closest('[data-field-row]');
                const key = row.querySelector('[data-field-key]');
                if (e.target.matches('[data-field-label]') && !key.dataset.touched && !key.readOnly) key.value = slug(e.target.value);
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
