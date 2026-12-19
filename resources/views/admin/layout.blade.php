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
            <span class="muted">{{ auth()->user()->name }}</span>
            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <button class="btn btn-secondary" type="submit">{{ __('admin.logout') }}</button>
            </form>
        </div>
    </header>

    <nav class="admin-nav">
        <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>{{ __('admin.nav.dashboard') }}</a>
        <a href="{{ route('admin.pages.index') }}" @class(['active' => request()->routeIs('admin.pages.*')])>{{ __('admin.nav.pages') }}</a>
        <a href="{{ route('admin.media.index') }}" @class(['active' => request()->routeIs('admin.media.*')])>{{ __('admin.nav.media') }}</a>
        <a href="{{ route('admin.publish.show') }}" @class(['active' => request()->routeIs('admin.publish.*')])>{{ __('admin.nav.publish') }}</a>
        <a href="{{ route('admin.redirects.index') }}" @class(['active' => request()->routeIs('admin.redirects.*')])>{{ __('admin.nav.redirects') }}</a>
        <a href="{{ route('admin.analytics') }}" @class(['active' => request()->routeIs('admin.analytics*')])>{{ __('admin.nav.analytics') }}</a>
        <span>{{ __('admin.nav.plugins') }} <small>{{ __('admin.nav.soon') }}</small></span>
        <a href="{{ route('admin.settings.edit') }}" @class(['active' => request()->routeIs('admin.settings.*')])>{{ __('admin.nav.settings') }}</a>
    </nav>

    <main class="admin-main">
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
