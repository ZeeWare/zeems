@extends('theme::layout')

@section('content')
    <article class="page">
        @include('theme::partials.staff-bar')
        <h1>{{ $page->title }}</h1>
        <div class="prose">
            {!! $page->html() !!}
        </div>
    </article>
@endsection
