{{-- An entry in a list: the archive and the "list of content" block. --}}
<li class="entry-card">
    @if ($image = $entry->image())
        <a class="entry-card-image" href="{{ url($entry->path()) }}" tabindex="-1" aria-hidden="true">{!! app(\App\Media\ResponsiveImages::class)->enhance('<img src="'.e($image).'" alt="" loading="lazy">') !!}</a>
    @endif
    <div>
        <h2 class="entry-card-title"><a href="{{ url($entry->path()) }}">{{ $entry->title }}</a></h2>
        @php($date = collect($entry->fieldList())->first(fn ($f) => in_array($f['field']->type, ['date', 'datetime'], true)))
        <p class="muted entry-card-meta">{{ $date ? $date['display'] : $entry->published_at?->locale(app()->getLocale())->isoFormat('LL') }}</p>
        @if ($excerpt = $entry->excerpt(160))
            <p>{{ $excerpt }}</p>
        @endif
    </div>
</li>
