@extends('admin.layout')

@section('title', __('admin.theme_settings.heading', ['name' => $manifest->name()]))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.theme_settings.heading', ['name' => $manifest->name()]) }}</h1>
        <a href="{{ route('admin.themes.index') }}">{{ __('admin.theme_settings.back') }}</a>
    </div>

    @unless ($active)
        <div class="alert alert-warning">{{ __('admin.theme_settings.not_active', ['name' => $manifest->name()]) }}</div>
    @endunless

    <div class="customizer">
        <form method="post" action="{{ route('admin.themes.customize.update', $manifest->slug) }}" class="settings customizer-form" id="customize-form">
            @csrf
            @method('put')

            <section class="card">
                <h2>{{ __('admin.theme_settings.identity') }}</h2>
                @foreach (['site_logo' => ['logo', $logo], 'site_icon' => ['icon', $icon]] as $name => [$label, $value])
                    <div class="field">
                        <label for="{{ $name }}">{{ __('admin.theme_settings.'.$label) }}</label>
                        <div class="image-setting">
                            <span class="image-setting-preview" data-image-preview="#{{ $name }}">
                                @if (old($name, $value))<img src="{{ url(old($name, $value)) }}" alt="">@endif
                            </span>
                            <input id="{{ $name }}" name="{{ $name }}" type="text" value="{{ old($name, $value) }}" placeholder="/media/…" @error($name) aria-invalid="true" @enderror>
                            <button type="button" class="btn btn-secondary btn-small" data-media-pick="url:#{{ $name }}">{{ __('admin.media.choose') }}</button>
                        </div>
                        @error($name)
                            <div class="error">{{ $message }}</div>
                        @else
                            <div class="hint">{{ __('admin.theme_settings.'.$label.'_hint') }}</div>
                        @enderror
                    </div>
                @endforeach
            </section>

            @forelse ($groups as $group => $fields)
                <section class="card">
                    <h2>{{ $group }}</h2>
                    @foreach ($fields as $field)
                        @php($name = $field['key'])
                        @php($id = 'theme-'.$name)
                        @php($value = old($name, $values[$name]))
                        @if ($field['type'] === 'checkbox')
                            <label class="checkbox">
                                <input type="hidden" name="{{ $name }}" value="0">
                                <input type="checkbox" name="{{ $name }}" value="1" @checked($value)>
                                {{ $field['label'] }}
                            </label>
                            @if ($field['hint'])<p class="hint deploy-hint">{{ $field['hint'] }}</p>@endif
                        @else
                            <div class="field">
                                <label for="{{ $id }}">{{ $field['label'] }}</label>
                                @switch($field['type'])
                                    @case('color')
                                        <div class="color-setting">
                                            <input id="{{ $id }}" name="{{ $name }}" type="color" value="{{ $value ?? $field['default'] ?? '#000000' }}" data-setting="{{ $name }}">
                                            <code data-color-code>{{ $value ?? $field['default'] }}</code>
                                            @if ($field['contrast_with'])
                                                <span class="badge" data-contrast="{{ $name }}" data-contrast-with="{{ $field['contrast_with'] }}"
                                                      title="{{ __('admin.theme_settings.contrast_title', ['other' => $fieldLabels[$field['contrast_with']] ?? $field['contrast_with']]) }}"></span>
                                            @endif
                                        </div>
                                        @break
                                    @case('font')
                                        <select id="{{ $id }}" name="{{ $name }}" data-setting="{{ $name }}">
                                            @foreach ($fonts as $key => $font)
                                                <option value="{{ $key }}" style="font-family: {{ $font['stack'] }}" @selected((string) $value === (string) $key)>{{ $font['label'] }}</option>
                                            @endforeach
                                        </select>
                                        @break
                                    @case('select')
                                        <select id="{{ $id }}" name="{{ $name }}" data-setting="{{ $name }}">
                                            @foreach ($field['options'] as $option => $label)
                                                <option value="{{ $option }}" @selected((string) $value === (string) $option)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @break
                                    @case('number')
                                        <div class="number-setting">
                                            @if ($field['min'] !== null && $field['max'] !== null)
                                                <input id="{{ $id }}" name="{{ $name }}" type="range" value="{{ $value }}" min="{{ $field['min'] }}" max="{{ $field['max'] }}" step="{{ $field['step'] ?? 1 }}" data-setting="{{ $name }}">
                                                <output data-range-output>{{ $value }}{{ $field['unit'] }}</output>
                                            @else
                                                <input id="{{ $id }}" name="{{ $name }}" type="number" value="{{ $value }}" step="{{ $field['step'] ?? 'any' }}"
                                                       @if ($field['min'] !== null) min="{{ $field['min'] }}" @endif @if ($field['max'] !== null) max="{{ $field['max'] }}" @endif data-setting="{{ $name }}">
                                                @if ($field['unit'])<span class="muted">{{ $field['unit'] }}</span>@endif
                                            @endif
                                        </div>
                                        @break
                                    @case('image')
                                        <div class="image-setting">
                                            <input id="{{ $id }}" name="{{ $name }}" type="text" value="{{ $value }}" placeholder="/media/…" data-setting="{{ $name }}">
                                            <button type="button" class="btn btn-secondary btn-small" data-media-pick="url:#{{ $id }}">{{ __('admin.media.choose') }}</button>
                                        </div>
                                        @break
                                    @case('textarea')
                                        <textarea id="{{ $id }}" name="{{ $name }}" rows="3">{{ $value }}</textarea>
                                        @break
                                    @default
                                        <input id="{{ $id }}" name="{{ $name }}" type="text" value="{{ $value }}">
                                @endswitch
                                @error($name)
                                    <div class="error">{{ $message }}</div>
                                @else
                                    @if ($field['hint'])<div class="hint">{{ $field['hint'] }}</div>@endif
                                @enderror
                            </div>
                        @endif
                    @endforeach
                </section>
            @empty
                <section class="card">
                    <p class="muted">{{ __('admin.theme_settings.none') }}</p>
                </section>
            @endforelse

            <div class="actions customizer-actions">
                @if ($groups !== [])
                    <button class="btn btn-secondary" type="submit" form="reset-form">{{ __('admin.theme_settings.reset') }}</button>
                @else
                    <span></span>
                @endif
                <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
            </div>
        </form>

        <div class="customizer-preview">
            <div class="customizer-preview-head">
                <span class="muted small">{{ __('admin.theme_settings.preview') }}</span>
                <div role="group" aria-label="{{ __('admin.theme_settings.preview') }}">
                    <button type="button" class="btn btn-secondary btn-small" aria-pressed="true" data-preview-width="">{{ __('admin.blocks.desktop') }}</button>
                    <button type="button" class="btn btn-secondary btn-small" aria-pressed="false" data-preview-width="390px">{{ __('admin.blocks.mobile') }}</button>
                </div>
            </div>
            <iframe src="{{ url('/') }}" title="{{ __('admin.theme_settings.preview') }}" id="customize-preview"></iframe>
            <p class="hint">{{ __('admin.theme_settings.preview_hint') }}</p>
        </div>
    </div>

    <form method="post" action="{{ route('admin.themes.customize.reset', $manifest->slug) }}" id="reset-form"
          onsubmit="return confirm(@js(__('admin.theme_settings.confirm_reset')))">
        @csrf
        @method('delete')
    </form>

    @include('admin.media.picker')

    <script>
    (function () {
        const data = @js($preview);
        const form = document.getElementById('customize-form');
        const frame = document.getElementById('customize-preview');
        const low = @js(__('admin.theme_settings.contrast_low'));
        const ok = @js(__('admin.theme_settings.contrast_ok'));

        // The same CSS as ThemeSettings::css(), from what is in the form now.
        function css() {
            const light = [], dark = [];
            data.fields.forEach(f => {
                const input = form.elements[f.key];
                if (!input || input.value === '') return;
                let value = input.value;
                if (f.type === 'font') value = data.fonts[value];
                else if (f.type === 'number') value = value + f.unit;
                else if (f.type === 'image') value = 'url("' + value.replace(/["\\]/g, '') + '")';
                if (!value) return;
                (f.scheme === 'dark' ? dark : light).push(f.css + ':' + value);
            });
            let out = light.length ? 'html:root{' + light.join(';') + '}' : '';
            if (dark.length) {
                const rules = dark.join(';');
                out += '@media (prefers-color-scheme:dark){html:root:not([data-scheme=light]){' + rules + '}}html:root[data-scheme=dark]{' + rules + '}';
            }
            return out;
        }

        function apply() {
            const doc = frame.contentDocument;
            if (!doc || !doc.head) return;
            let style = doc.getElementById('zeems-customize');
            if (!style) {
                style = doc.createElement('style');
                style.id = 'zeems-customize';
                doc.head.appendChild(style);
            }
            style.textContent = css();
        }

        function luminance(hex) {
            const c = [1, 3, 5].map(i => parseInt(hex.substr(i, 2), 16) / 255)
                .map(v => v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4));
            return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
        }

        function contrast() {
            document.querySelectorAll('[data-contrast]').forEach(badge => {
                const a = form.elements[badge.dataset.contrast], b = form.elements[badge.dataset.contrastWith];
                if (!a || !b) return;
                const [hi, lo] = [luminance(a.value), luminance(b.value)].sort((x, y) => y - x);
                const ratio = Math.round((hi + 0.05) / (lo + 0.05) * 10) / 10;
                badge.textContent = (ratio < 4.5 ? low : ok).replace(':ratio', ratio.toLocaleString(document.documentElement.lang));
                badge.className = 'badge ' + (ratio < 4.5 ? 'badge-warn' : 'badge-ok');
            });
        }

        form.addEventListener('input', e => {
            const t = e.target;
            if (t.type === 'color') t.parentElement.querySelector('[data-color-code]').textContent = t.value;
            if (t.type === 'range') {
                const f = data.fields.find(f => f.key === t.name);
                t.parentElement.querySelector('[data-range-output]').textContent = t.value + (f ? f.unit : '');
            }
            const img = document.querySelector('[data-image-preview="#' + t.id + '"]');
            if (img) img.innerHTML = t.value ? '<img alt="">' : '';
            if (img && t.value) img.firstChild.src = t.value;
            apply();
            contrast();
        });

        frame.addEventListener('load', apply);
        contrast();

        document.querySelectorAll('[data-preview-width]').forEach(b => b.addEventListener('click', () => {
            document.querySelectorAll('[data-preview-width]').forEach(o => o.setAttribute('aria-pressed', o === b ? 'true' : 'false'));
            frame.style.width = b.dataset.previewWidth || '';
        }));
    })();
    </script>
@endsection
