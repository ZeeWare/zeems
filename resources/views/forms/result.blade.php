{{-- What a visitor without JavaScript sees when a form could not be sent (or was sent from a page ZeeMS does not know). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $ok ? $message : __('front.forms.errors.check') }} – {{ \App\Models\Setting::get('site.name', config('app.name')) }}</title>
    <style>
        body { font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1f1f1f; max-width: 36rem; margin: 4rem auto; padding: 0 1.25rem; }
        h1 { font-size: 1.4rem; }
        li { margin: .25rem 0; }
        a { color: #1a73e8; }
    </style>
</head>
<body>
<main>
    @if ($ok)
        <h1>{{ $message }}</h1>
    @else
        <h1>{{ __('front.forms.errors.check') }}</h1>
        <ul>
            @foreach ($problems as $problem)
                <li><strong>{{ $problem['label'] }}:</strong> {{ $problem['message'] }}</li>
            @endforeach
        </ul>
    @endif
    @if ($back)
        <p><a href="{{ $back }}" onclick="if (history.length > 1) { history.back(); return false; }">{{ __('front.forms.back') }}</a></p>
    @endif
</main>
</body>
</html>
