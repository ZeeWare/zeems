{{-- Used when the active theme and zee-starter have no template of their own. --}}
{{--
    The list of a content type's entries, at /<prefix>. A theme can have its
    own per type: archive-<handle>.blade.php. $pagination has page,
    last_page, total, prev and next. On a category or tag page, $term has
    the field and the label; $filters lists the category and tag pages.
--}}
@extends('theme::layout')

@section('content')
    <section class="archive archive-{{ $type->handle }}">
        @if ($term ?? null)
            <p class="entry-type"><a href="{{ url($type->path()) }}">{{ $type->name_plural }}</a> › {{ $term['field']->label }}</p>
            <h1>{{ $term['label'] }}</h1>
        @else
            <h1>{{ $type->name_plural }}</h1>
        @endif

        @foreach ($filters ?? [] as $filter)
            <nav class="archive-filter" aria-label="{{ $filter['field']->label }}">
                <span class="muted">{{ $filter['field']->label }}:</span>
                @foreach ($filter['terms'] as $item)
                    <a href="{{ $item['url'] }}" @if (($term['slug'] ?? null) === $item['slug'] && ($term['field']->key ?? null) === $filter['field']->key) aria-current="page" @endif>{{ $item['label'] }}</a>
                @endforeach
            </nav>
        @endforeach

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
