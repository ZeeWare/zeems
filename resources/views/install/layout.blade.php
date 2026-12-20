<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('installer.steps.'.$step) }} · {{ __('installer.title') }}</title>
    <link rel="stylesheet" href="{{ asset('zeems/zeems.css') }}">
</head>
<body>
<main class="install">
    <header class="install-header">
        <span class="zee-logo"><span class="zee-logo-mark" aria-hidden="true">Z</span> ZeeMS</span>
        <span class="muted small">{{ __('installer.title') }}</span>
    </header>

    @php($current = array_search($step, [...$steps, 'done'], true))
    <ol class="stepper">
        @foreach ($steps as $i => $name)
            <li class="{{ $i < $current ? 'done' : ($i === $current ? 'current' : '') }}">{{ __('installer.steps.'.$name) }}</li>
        @endforeach
    </ol>

    <div class="card">
        @yield('content')
    </div>
</main>
</body>
</html>
