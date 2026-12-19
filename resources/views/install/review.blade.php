@extends('install.layout')

@section('content')
    <h1>{{ __('installer.review.heading') }}</h1>
    <p class="muted">{{ __('installer.review.intro') }}</p>

    @error('install')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror

    <div class="summary-heading">
        <h2>{{ __('installer.steps.database') }}</h2>
        <a href="{{ route('install.database') }}">{{ __('installer.review.edit') }}</a>
    </div>
    <table class="summary">
        <tr><th>{{ __('installer.database.driver') }}</th><td>{{ $drivers[$database['driver']] ?? $database['driver'] }}</td></tr>
        @if ($database['driver'] === 'sqlite')
            <tr><th>{{ __('installer.database.sqlite_path') }}</th><td>{{ $database['database'] }}</td></tr>
        @else
            <tr><th>{{ __('installer.database.host') }}</th><td>{{ $database['host'] }}:{{ $database['port'] }}</td></tr>
            <tr><th>{{ __('installer.database.name') }}</th><td>{{ $database['database'] }}</td></tr>
            <tr><th>{{ __('installer.database.username') }}</th><td>{{ $database['username'] }}</td></tr>
        @endif
        @if ($database['prefix'])
            <tr><th>{{ __('installer.database.prefix') }}</th><td>{{ $database['prefix'] }}</td></tr>
        @endif
    </table>

    <div class="summary-heading">
        <h2>{{ __('installer.steps.site') }}</h2>
        <a href="{{ route('install.site') }}">{{ __('installer.review.edit') }}</a>
    </div>
    <table class="summary">
        <tr><th>{{ __('installer.site.name') }}</th><td>{{ $site['name'] }}</td></tr>
        <tr><th>{{ __('installer.site.url') }}</th><td>{{ $site['url'] }}</td></tr>
        <tr><th>{{ __('installer.site.locale') }}</th><td>{{ $locales[$site['locale']] ?? $site['locale'] }}</td></tr>
        <tr><th>{{ __('installer.site.timezone') }}</th><td>{{ $site['timezone'] }}</td></tr>
        <tr><th>{{ __('installer.site.mode') }}</th><td>{{ __('installer.site.modes.'.$site['mode']) }}</td></tr>
    </table>

    <div class="summary-heading">
        <h2>{{ __('installer.steps.admin') }}</h2>
        <a href="{{ route('install.admin') }}">{{ __('installer.review.edit') }}</a>
    </div>
    <table class="summary">
        <tr><th>{{ __('installer.admin.name') }}</th><td>{{ $admin['name'] }}</td></tr>
        <tr><th>{{ __('installer.admin.email') }}</th><td>{{ $admin['email'] }}</td></tr>
    </table>

    <form method="post" action="{{ route('install.review') }}" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = @js(__('installer.review.installing'))">
        @csrf
        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.admin') }}">{{ __('installer.back') }}</a>
            <button class="btn btn-primary" type="submit">{{ __('installer.review.install') }}</button>
        </div>
    </form>
@endsection
