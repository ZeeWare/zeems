{{-- Used when the active theme and zee-starter have no template of their own. --}}
{{--
    One entry of a content type. A theme can have its own template per type:
    entry-<handle>.blade.php, e.g. entry-event.blade.php.
    $entry->field('key') is a field's value, $entry->display('key') the value
    formatted for visitors, and $entry->fieldList() all filled-in fields.
--}}
@extends('theme::layout')

@section('content')
    <article class="page entry entry-{{ $type->handle }}">
        @staff
            <div class="staff-bar">
                @unless ($entry->isPublished())<span>{{ __('front.draft') }}</span>@endunless
                @can('update', $entry)
                    <a href="{{ route('admin.entries.edit', [$type, $entry]) }}">{{ __('front.edit') }}</a>
                @endcan
            </div>
        @endstaff

        @if ($type->hasArchive())
            <p class="entry-type"><a href="{{ url($type->path()) }}">{{ $type->name_plural }}</a></p>
        @endif
        <h1>{{ $entry->title }}</h1>

        @php($fields = array_filter($entry->fieldList(), fn ($f) => ! in_array($f['field']->type, ['markdown', 'textarea', 'image', 'group'], true)))
        @if ($image = $entry->image())
            <figure class="entry-image">{!! app(\App\Media\ResponsiveImages::class)->enhance('<img src="'.e($image).'" alt="'.e($entry->title).'">') !!}</figure>
        @endif
        @if ($fields)
            <dl class="entry-facts">
                @foreach ($fields as $item)
                    <dt>{{ $item['field']->label }}</dt>
                    <dd>{{ $item['display'] }}</dd>
                @endforeach
            </dl>
        @endif

        <div class="prose">
            @foreach ($entry->fieldList() as $item)
                @if (in_array($item['field']->type, ['markdown', 'textarea'], true))
                    <div class="entry-text entry-{{ $item['field']->key }}">{{ $item['display'] }}</div>
                @endif
            @endforeach
            {!! $entry->html() !!}
        </div>

        @foreach ($entry->fieldList() as $item)
            @if ($item['field']->type === 'group')
                <section class="entry-section entry-{{ $item['field']->key }}">
                    <h2>{{ $item['field']->label }}</h2>
                    {{ $item['display'] }}
                </section>
            @endif
        @endforeach

        {{-- Entries of other types that link here, e.g. the events at a place. --}}
        @if ($entry->exists && ($linked = $entry->linkedFrom())->isNotEmpty())
            <section class="entry-linked">
                <h2>{{ __('front.archive.linked') }}</h2>
                <ul class="entry-list">
                    @foreach ($linked as $item)
                        @include(view()->exists('theme::partials.entry-card') ? 'theme::partials.entry-card' : 'content.entry-card', ['entry' => $item])
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
@endsection
