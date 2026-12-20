{{-- Shared frame for ZeeMS's own error pages. It stands alone (no database, no session) so it works whatever broke. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title')</title>
    <style>
        body { font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1f1f1f; background: #fff; max-width: 36rem; margin: 4rem auto; padding: 0 1.25rem; }
        .code { font-size: .85rem; letter-spacing: .08em; color: #6b6b6b; margin: 0; }
        h1 { font-size: 1.4rem; margin: .25rem 0 1rem; }
        a { color: #1a73e8; }
        @media (prefers-color-scheme: dark) {
            body { color: #e8e8e8; background: #141414; }
            .code { color: #9a9a9a; }
            a { color: #8ab4f8; }
        }
    </style>
</head>
<body>
<main>
    <p class="code">@yield('code')</p>
    <h1>@yield('title')</h1>
    @yield('message')
    <p><a href="{{ url()->previous() ?: url('/') }}" onclick="if (history.length > 1) { history.back(); return false; }">{{ __('errors.back') }}</a></p>
</main>
</body>
</html>
