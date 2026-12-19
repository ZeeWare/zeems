<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · ZeeMS</title>
    <link rel="stylesheet" href="{{ asset('zeems/zeems.css') }}">
</head>
<body>
<div class="admin">
    <header class="admin-top">
        <div class="admin-top-left">
            <a class="zee-logo" href="{{ route('admin.dashboard') }}"><span class="zee-logo-mark">Z</span> ZeeMS</a>
            <span class="site">{{ \App\Models\Setting::get('site.name', config('app.name')) }}</span>
        </div>
        <div class="admin-top-right">
            <a class="btn btn-secondary" href="{{ url('/') }}" target="_blank" rel="noopener">{{ __('admin.view_site') }}</a>
            <a class="account-link" href="{{ route('admin.account.edit') }}" title="{{ __('admin.account.heading') }}">
                {{ auth()->user()->name }} <span class="muted small">· {{ auth()->user()->roleEnum()->label() }}</span>
            </a>
            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <button class="btn btn-secondary" type="submit">{{ __('admin.logout') }}</button>
            </form>
        </div>
    </header>

    <nav class="admin-nav">
        <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>{{ __('admin.nav.dashboard') }}</a>
        @can('pages.create')
            <a href="{{ route('admin.pages.index') }}" @class(['active' => request()->routeIs('admin.pages.*')])>{{ __('admin.nav.pages') }}</a>
        @endcan
        @can('media.upload')
            <a href="{{ route('admin.media.index') }}" @class(['active' => request()->routeIs('admin.media.*')])>{{ __('admin.nav.media') }}</a>
        @endcan
        @can('site.publish')
            <a href="{{ route('admin.publish.show') }}" @class(['active' => request()->routeIs('admin.publish.*')])>{{ __('admin.nav.publish') }}</a>
        @endcan
        @can('redirects.manage')
            <a href="{{ route('admin.redirects.index') }}" @class(['active' => request()->routeIs('admin.redirects.*')])>{{ __('admin.nav.redirects') }}</a>
        @endcan
        @can('analytics.view')
            <a href="{{ route('admin.analytics') }}" @class(['active' => request()->routeIs('admin.analytics*')])>{{ __('admin.nav.analytics') }}</a>
        @endcan
        @can('settings.manage')
            <span>{{ __('admin.nav.plugins') }} <small>{{ __('admin.nav.soon') }}</small></span>
        @endcan
        @can('users.manage')
            <a href="{{ route('admin.users.index') }}" @class(['active' => request()->routeIs('admin.users.*')])>{{ __('admin.nav.users') }}</a>
        @endcan
        @can('settings.manage')
            <a href="{{ route('admin.settings.edit') }}" @class(['active' => request()->routeIs('admin.settings.*')])>{{ __('admin.nav.settings') }}</a>
        @endcan
    </nav>

    <main class="admin-main">
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @error('user')
            <div class="alert alert-error" role="alert">{{ $message }}</div>
        @enderror
        @yield('content')
    </main>
</div>
</body>
</html>
