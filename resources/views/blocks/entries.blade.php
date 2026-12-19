{{-- A list of entries of a content type. Themes style .zeems-entries, or replace templates/blocks/entries.blade.php. --}}
@if ($entries->isNotEmpty())
    <section class="zeems-entries zeems-entries-{{ $type->handle }}">
        @if ($heading !== '')
            <h2>{{ $heading }}</h2>
        @endif
        <ul class="entry-list">
            @foreach ($entries as $entry)
                @if (view()->exists('theme::partials.entry-card'))
                    @include('theme::partials.entry-card', ['entry' => $entry])
                @else
                    <li><a href="{{ url($entry->path()) }}">{{ $entry->title }}</a></li>
                @endif
            @endforeach
        </ul>
        @if ($more && $type->hasArchive())
            <p><a href="{{ url($type->path()) }}">{{ __('front.archive.all', ['name' => $type->name_plural]) }} →</a></p>
        @endif
    </section>
@endif
