<!DOCTYPE html>
@php($scheme = $theme->setting('color_scheme', 'auto'))
<html lang="{{ $site['locale'] }}"{!! ($site['dir'] ?? 'ltr') === 'rtl' ? ' dir="rtl"' : '' !!}@if (in_array($scheme, ['light', 'dark'], true)) data-scheme="{{ $scheme }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-zeems.head :seo="$seo" />
    <link rel="stylesheet" href="{{ $theme->asset('theme.css') }}">
</head>
<body>
    <a class="skip" href="#main">{{ __('front.skip') }}</a><x-zeems.language-suggestion :languages="$languages ?? []" />


    @include('theme::partials.header')

    <main id="main" class="container">
        @yield('content')
    </main>

    @include('theme::partials.footer')

    <x-zeems.consent />
</body>
</html>
