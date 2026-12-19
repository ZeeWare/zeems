{{--
    The languages of a page or entry, under its heading: links to the
    translations, and a button to translate into the languages it lacks.
    $translations: list of ['language' => Language, 'model' => ?Model, 'edit' => ?string, 'current' => bool]
    $translateUrl: where to POST {locale} to start a translation.
--}}
@if (count($translations) > 1)
    <div class="language-bar" aria-label="{{ __('admin.languages.translations') }}">
        <span class="muted">{{ __('admin.languages.translations') }}:</span>
        @foreach ($translations as $row)
            @if ($row['current'])
                <span class="pill">{{ $row['language']->name }}</span>
            @elseif ($row['model'])
                <a href="{{ $row['edit'] }}" hreflang="{{ $row['language']->code }}">{{ $row['language']->name }}</a>
                @unless ($row['model']->isPublished())<span class="muted small">({{ __('admin.pages.statuses.'.$row['model']->displayStatus()) }})</span>@endunless
            @elseif ($translateUrl)
                <form method="post" action="{{ $translateUrl }}" class="inline">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $row['language']->code }}">
                    <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.languages.translate_to', ['name' => $row['language']->name]) }}</button>
                </form>
            @endif
        @endforeach
        @if ($source ?? null)
            <span class="muted small">· {{ __('admin.languages.source', ['name' => $source->language()->name]) }}</span>
        @endif
    </div>
@endif
