@extends('install.layout')

@section('content')
    <h1>{{ __('installer.site.heading') }}</h1>

    <form method="post" action="{{ route('install.site') }}">
        @csrf
        @include('install.partials.input', ['name' => 'name', 'label' => __('installer.site.name'), 'value' => $values['name'], 'required' => true])
        @include('install.partials.input', ['name' => 'url', 'label' => __('installer.site.url'), 'value' => $values['url'], 'type' => 'url', 'required' => true])

        <div class="row">
            <div class="field">
                <label for="locale">{{ __('installer.site.locale') }}</label>
                <select id="locale" name="locale">
                    @foreach ($locales as $code => $label)
                        <option value="{{ $code }}" @selected(old('locale', $values['locale']) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="timezone">{{ __('installer.site.timezone') }}</label>
                <select id="timezone" name="timezone">
                    @foreach ($timezones as $tz)
                        <option value="{{ $tz }}" @selected(old('timezone', $values['timezone']) === $tz)>{{ $tz }}</option>
                    @endforeach
                </select>
                @error('timezone')<div class="error">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="field">
            <label>{{ __('installer.site.mode') }}</label>
            <div class="options">
                @foreach (['dynamic', 'static'] as $mode)
                    <label class="option">
                        <input type="radio" name="mode" value="{{ $mode }}" @checked(old('mode', $values['mode']) === $mode)>
                        <strong>{{ __('installer.site.modes.'.$mode) }}</strong>
                        <span class="hint">{{ __('installer.site.modes.'.$mode.'_hint') }}</span>
                    </label>
                @endforeach
            </div>
            <div class="hint">{{ __('installer.site.mode_hint') }}</div>
        </div>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.database') }}">{{ __('installer.back') }}</a>
            <button class="btn btn-primary" type="submit">{{ __('installer.next') }}</button>
        </div>
    </form>
@endsection
