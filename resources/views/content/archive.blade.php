{{-- Used when the active theme and zee-starter have no template of their own. --}}
{{--
    The list of a content type's entries, at /<prefix>. A theme can have its
    own per type: archive-<handle>.blade.php. $pagination has page,
    last_page, total, prev and next.
--}}
@extends('theme::layout')

@section('content')
    <section class="archive archive-{{ $type->handle }}">
        <h1>{{ $type->name_plural }}</h1>

        @if ($entries->isEmpty())
            <p class="muted">{{ __('front.archive.empty') }}</p>
        @else
            <ul class="entry-list">
                @foreach ($entries as $entry)
                    @include(view()->exists('theme::partials.entry-card') ? 'theme::partials.entry-card' : 'content.entry-card', ['entry' => $entry])
                @endforeach
            </ul>
        @endif

        @if ($pagination['last_page'] > 1)
            <nav class="pagination" aria-label="{{ __('front.archive.pages') }}">
                @if ($pagination['prev'])<a href="{{ $pagination['prev'] }}" rel="prev">← {{ __('front.archive.newer') }}</a>@else<span></span>@endif
                <span class="muted">{{ __('front.archive.page_of', ['page' => $pagination['page'], 'last' => $pagination['last_page']]) }}</span>
                @if ($pagination['next'])<a href="{{ $pagination['next'] }}" rel="next">{{ __('front.archive.older') }} →</a>@else<span></span>@endif
            </nav>
        @endif
    </section>
@endsection
