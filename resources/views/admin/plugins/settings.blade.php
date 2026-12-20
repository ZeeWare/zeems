@extends('admin.layout')

@section('title', $manifest->name())

@section('content')
    <div class="page-head">
        <h1>{{ $manifest->name() }}</h1>
        <a href="{{ route('admin.plugins.index') }}">{{ __('admin.plugins.back') }}</a>
    </div>

    <form method="post" action="{{ route('admin.plugins.settings.update', $manifest->slug) }}" class="settings">
        @csrf
        @method('put')

        <section class="card">
            @if ($manifest->description())
                <p class="muted">{{ $manifest->description() }}</p>
            @endif

            @foreach ($manifest->settings() as $field)
                @php($name = $field['key'])
                @php($id = 'plugin-'.$name)
                @if ($field['type'] === 'checkbox')
                    <label class="checkbox">
                        <input type="hidden" name="{{ $name }}" value="0">
                        <input type="checkbox" name="{{ $name }}" value="1" @checked(old($name, $values[$name]))>
                        {{ $field['label'] }}
                    </label>
                    @if ($field['hint'])<p class="hint deploy-hint">{{ $field['hint'] }}</p>@endif
                @else
                    <div class="field">
                        <label for="{{ $id }}">{{ $field['label'] }}</label>
                        @if ($field['type'] === 'textarea')
                            <textarea id="{{ $id }}" name="{{ $name }}" rows="4" @error($name) aria-invalid="true" @enderror>{{ old($name, $values[$name]) }}</textarea>
                        @elseif ($field['type'] === 'select')
                            <select id="{{ $id }}" name="{{ $name }}">
                                @foreach ($field['options'] as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old($name, $values[$name]) === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="{{ $id }}" name="{{ $name }}"
                                type="{{ in_array($field['type'], ['url', 'email', 'number', 'password'], true) ? ($field['type'] === 'url' ? 'text' : $field['type']) : 'text' }}"
                                @if ($field['type'] === 'url') inputmode="url" @endif
                                value="{{ $field['type'] === 'password' ? '' : old($name, $values[$name]) }}"
                                @if ($field['type'] === 'password') autocomplete="new-password" @if (in_array($name, $stored, true)) placeholder="{{ __('admin.deploy.secret_kept') }}" @endif @endif
                                @error($name) aria-invalid="true" @enderror>
                        @endif
                        @error($name)
                            <div class="error">{{ $message }}</div>
                        @else
                            @if ($field['hint'])<div class="hint">{{ $field['hint'] }}</div>@endif
                        @enderror
                    </div>
                @endif
            @endforeach

            <div class="actions">
                <span></span>
                <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
            </div>
        </section>
    </form>
@endsection
