@php($siteName = \App\Models\Setting::get('site.name', config('app.name')))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $siteName }}</title>
    <link rel="stylesheet" href="{{ asset('zeems/zeems.css') }}">
</head>
<body>
{{-- Placeholder until the theme system renders the front end. --}}
<main class="login">
    <div class="card" style="text-align:center">
        <h1>{{ $siteName }}</h1>
        <p class="muted">Powered by ZeeMS</p>
        <a class="btn btn-secondary" href="{{ route('admin.dashboard') }}">Admin</a>
    </div>
</main>
</body>
</html>
