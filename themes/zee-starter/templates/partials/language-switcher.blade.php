{{--
    Language switcher: links to this page in every language, or to that
    language's home page when the page has not been translated. Shows only
    on sites with more than one language. Any theme can include it with
    @include('theme::partials.language-switcher').
--}}
@if (count($languages ?? []) > 1)
    <nav class="language-switcher" aria-label="{{ __('front.languages') }}">
        <ul>
            @foreach ($languages as $language)
                <li>
                    <a href="{{ $language['url'] }}" hreflang="{{ $language['hreflang'] }}" lang="{{ $language['code'] }}" @if ($language['current']) aria-current="true" @endif>{{ $language['name'] }}</a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
