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
            <span class="muted">{{ auth()->user()->name }}</span>
            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <button class="btn btn-secondary" type="submit">{{ __('admin.logout') }}</button>
            </form>
        </div>
    </header>

    <nav class="admin-nav">
        <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>{{ __('admin.nav.dashboard') }}</a>
        @foreach (['pages', 'media', 'seo', 'analytics', 'themes', 'plugins', 'settings'] as $item)
            <span>{{ __('admin.nav.'.$item) }} <small>{{ __('admin.nav.soon') }}</small></span>
        @endforeach
    </nav>

    <main class="admin-main">
        @yield('content')
    </main>
</div>
</body>
</html>
