{{--
    The languages of a page or entry, under its heading: links to the
    translations, and a button to translate into the languages it lacks.
    $translations: list of ['language' => Language, 'model' => ?Model, 'edit' => ?string, 'current' => bool]
    $translateUrl: where to POST {locale} to start a translation.
    $subject, $upToDateUrl: the page or entry, and where to POST when its
    source's changes have been translated.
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
                @if ($row['model']->isOutdated())<span class="badge badge-warn" title="{{ __('admin.languages.outdated_hint') }}">{{ __('admin.languages.outdated') }}</span>@endif
            @elseif ($translateUrl && auth()->user()->canWriteLanguage($row['language']->code))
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

@if (($subject ?? null) && $subject->exists && $subject->isOutdated())
    @php($changes = $subject->sourceChanges())
    <details class="alert alert-warning outdated" open>
        <summary>{{ __('admin.languages.outdated_heading', ['name' => $subject->source()->language()->name, 'count' => count($changes)]) }}</summary>
        <ul class="changes">
            @foreach ($changes as $change)
                <li>
                    <strong>{{ $change['part'] === 'block' ? __('admin.languages.change_block', ['type' => $change['label']]) : ($change['part'] === 'field' ? $change['label'] : __('admin.languages.parts.'.$change['part'])) }}</strong>
                    @if ($change['before'] !== '')<del>{{ \Illuminate\Support\Str::limit($change['before'], 300) }}</del>@endif
                    @if ($change['after'] !== '')<ins>{{ \Illuminate\Support\Str::limit($change['after'], 300) }}</ins>@endif
                </li>
            @endforeach
        </ul>
        @if ($upToDateUrl ?? null)
            <form method="post" action="{{ $upToDateUrl }}" class="inline">
                @csrf
                <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.languages.mark_up_to_date') }}</button>
            </form>
        @endif
    </details>
@endif
