@extends('theme::layout')

@section('content')
    @if ($page)
        <article class="page home">
            @include('theme::partials.staff-bar')
            <h1>{{ $page->title }}</h1>
            <div class="prose">
                {!! $page->html() !!}
            </div>
        </article>
    @else
        <section class="hero">
            <h1>{{ $site['name'] }}</h1>
            @if ($site['tagline'])<p class="lead">{{ $site['tagline'] }}</p>@endif
            <p class="muted">{{ __('front.empty') }}</p>
        </section>
    @endif
@endsection
