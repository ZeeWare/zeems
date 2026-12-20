@extends('install.layout')

@section('content')
    <h1>{{ __('installer.welcome.heading') }}</h1>
    <p class="muted">{{ __('installer.welcome.intro') }}</p>

    <form method="post" action="{{ route('install.welcome') }}">
        @csrf
        <div class="field">
            <label for="locale">{{ __('installer.welcome.language') }}</label>
            <select id="locale" name="locale" onchange="document.documentElement.lang = this.value">
                @foreach ($locales as $code => $label)
                    <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="actions">
            <span></span>
            <button class="btn btn-primary" type="submit">{{ __('installer.next') }}</button>
        </div>
    </form>
@endsection
