{{-- One language of a row in a list: its status, or a button to translate. $translation, $editUrl, $translateUrl, $code. --}}
<td class="lang-cell">
    @if ($translation)
        <a href="{{ $editUrl($translation) }}" title="{{ __('admin.pages.statuses.'.$translation->displayStatus()) }}">
            <span @class(['badge', 'badge-ok' => $translation->isPublished(), 'badge-info' => $translation->displayStatus() === 'review', 'badge-warn' => ! $translation->isPublished() && $translation->displayStatus() !== 'review'])>{{ __('admin.pages.statuses.'.$translation->displayStatus()) }}</span>
        </a>
    @else
        <form method="post" action="{{ $translateUrl }}" class="inline">
            @csrf
            <input type="hidden" name="locale" value="{{ $code }}">
            <button class="link-button" type="submit" title="{{ __('admin.languages.translate_to', ['name' => \App\Languages\Languages::find($code)?->name]) }}">+ {{ __('admin.languages.translate') }}</button>
        </form>
    @endif
</td>
