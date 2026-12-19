@extends('theme::layout')

@section('content')
    <section class="hero">
        <p class="eyebrow">404</p>
        <h1>{{ __('front.not_found.title') }}</h1>
        <p class="lead">{{ __('front.not_found.text') }}</p>
        <p><a class="button" href="{{ url('/') }}">{{ __('front.not_found.home') }}</a></p>
    </section>
@endsection
