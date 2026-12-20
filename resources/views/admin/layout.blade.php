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
            <a class="zee-logo" href="{{ route('admin.dashboard') }}"><span class="zee-logo-mark" aria-hidden="true">Z</span> ZeeMS</a>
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
        @can('pages.create')
            @foreach (\App\Models\ContentType::cached() as $navType)
                <a href="{{ route('admin.entries.index', $navType) }}" @class(['active' => request()->routeIs('admin.entries.*') && request()->route('contentType')?->is($navType)])>{{ $navType->name_plural }}</a>
            @endforeach
        @endcan
        @can('media.upload')
            <a href="{{ route('admin.media.index') }}" @class(['active' => request()->routeIs('admin.media.*')])>{{ __('admin.nav.media') }}</a>
        @endcan
        @can('site.publish')
            <a href="{{ route('admin.publish.show') }}" @class(['active' => request()->routeIs('admin.publish.*')])>{{ __('admin.nav.publish') }}</a>
        @endcan
        @can('forms.manage')
            @php($unreadForms = \App\Models\FormSubmission::query()->whereNull('read_at')->count())
            <a href="{{ route('admin.forms.index') }}" @class(['active' => request()->routeIs('admin.forms.*')])>
                {{ __('admin.nav.forms') }}@if ($unreadForms > 0) <span class="nav-count" title="{{ trans_choice('forms.unread', $unreadForms, ['count' => $unreadForms]) }}">{{ $unreadForms }}</span>@endif
            </a>
        @endcan
        @can('redirects.manage')
            <a href="{{ route('admin.redirects.index') }}" @class(['active' => request()->routeIs('admin.redirects.*')])>{{ __('admin.nav.redirects') }}</a>
        @endcan
        @can('analytics.view')
            <a href="{{ route('admin.analytics') }}" @class(['active' => request()->routeIs('admin.analytics*')])>{{ __('admin.nav.analytics') }}</a>
        @endcan
        @foreach (app(\App\Plugins\PluginManager::class)->menu() as $item)
            @if (\Illuminate\Support\Facades\Route::has($item['route']) && auth()->user()->can($item['permission']))
                <a href="{{ route($item['route']) }}" @class(['active' => request()->routeIs($item['route'].'*', 'admin.plugin.'.$item['plugin'].'.*')])>{{ $item['label'] }}</a>
            @endif
        @endforeach
        @can('plugins.manage')
            <a href="{{ route('admin.plugins.index') }}" @class(['active' => request()->routeIs('admin.plugins.index', 'admin.plugins.settings')])>{{ __('admin.nav.plugins') }}</a>
        @endcan
        @can('content_types.manage')
            <a href="{{ route('admin.content-types.index') }}" @class(['active' => request()->routeIs('admin.content-types.*')])>{{ __('admin.nav.content_types') }}</a>
        @endcan
        @can('themes.manage')
            <a href="{{ route('admin.themes.index') }}" @class(['active' => request()->routeIs('admin.themes.*')])>{{ __('admin.nav.themes') }}</a>
        @endcan
        @if (auth()->user()->can('plugins.manage') || auth()->user()->can('themes.manage'))
            @php($storeUpdates = app(\App\Store\Updates::class)->count())
            <a href="{{ route($storeUpdates > 0 ? 'admin.store.updates' : 'admin.store.index') }}" @class(['active' => request()->routeIs('admin.store.*')])>
                {{ __('admin.nav.store') }}@if ($storeUpdates > 0) <span class="nav-count" title="{{ trans_choice('admin.store.updates_count', $storeUpdates, ['count' => $storeUpdates]) }}">{{ $storeUpdates }}</span>@endif
            </a>
        @endif
        @can('users.manage')
            <a href="{{ route('admin.users.index') }}" @class(['active' => request()->routeIs('admin.users.*')])>{{ __('admin.nav.users') }}</a>
            @if (config('zeems.mcp.enabled'))
                <a href="{{ route('admin.ai.index') }}" @class(['active' => request()->routeIs('admin.ai.*')])>{{ __('admin.nav.ai') }}</a>
            @endif
        @endcan
        @can('zeems.update')
            @php($zeemsUpdate = app(\App\Updates\CoreUpdates::class)->cached())
            <a href="{{ route('admin.updates.index') }}" @class(['active' => request()->routeIs('admin.updates.*')])>
                {{ __('admin.nav.updates') }}@if ($zeemsUpdate) <span @class(['nav-count', 'nav-count-alert' => $zeemsUpdate['security']]) title="{{ __($zeemsUpdate['security'] ? 'admin.updates.security_available' : 'admin.updates.available', ['version' => $zeemsUpdate['release']->version]) }}">1</span>@endif
            </a>
        @endcan
        @can('settings.manage')
            <a href="{{ route('admin.languages.index') }}" @class(['active' => request()->routeIs('admin.languages.*')])>{{ __('admin.nav.languages') }}</a>
            <a href="{{ route('admin.settings.edit') }}" @class(['active' => request()->routeIs('admin.settings.*')])>{{ __('admin.nav.settings') }}</a>
            <a href="{{ route('admin.api.show') }}" @class(['active' => request()->routeIs('admin.api.*')])>{{ __('admin.nav.api') }}</a>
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
