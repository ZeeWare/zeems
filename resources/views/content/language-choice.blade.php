{{--
    "/" in static builds when every language has a prefix: a page to choose
    one. A theme can have its own: language-choice.blade.php. In dynamic mode
    "/" sends visitors to their language instead.
--}}
@extends('theme::layout')

@section('content')
    <section class="language-choice">
        <h1>{{ \App\Seo\SeoMeta::siteName() }}</h1>
        <ul>
            @foreach ($languages as $language)
                <li><a href="{{ $language->url('/') }}" hreflang="{{ $language->hreflang() }}" lang="{{ $language->code }}">{{ $language->name }}</a></li>
            @endforeach
        </ul>
    </section>
@endsection
