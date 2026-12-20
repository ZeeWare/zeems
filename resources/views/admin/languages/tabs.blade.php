{{-- The language a list shows, on sites with several languages. $route, $params, $locale, $languages. --}}
@if (count($languages) > 1)
    <nav class="tabs tabs-languages" aria-label="{{ __('admin.languages.language') }}">
        @foreach ($languages as $code => $language)
            <a href="{{ route($route, $params + ['locale' => $code]) }}" @class(['active' => $locale === $code]) hreflang="{{ $code }}">
                {{ $language->name }}@unless ($language->published) <span class="muted small">({{ __('admin.languages.unpublished') }})</span>@endunless
            </a>
        @endforeach
    </nav>
@endif
