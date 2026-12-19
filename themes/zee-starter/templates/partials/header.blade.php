<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="{{ $site['home'] ?? url('/') }}">{{ $site['name'] }}</a>
        @if ($navigation->count() > 1 || ($contentTypes ?? []) !== [])
            <nav aria-label="Main">
                <ul>
                    @foreach ($navigation as $item)
                        <li>
                            <a href="{{ url($item->path()) }}" @if (url()->current() === url($item->path())) aria-current="page" @endif>{{ $item->title }}</a>
                        </li>
                    @endforeach
                    @foreach ($contentTypes ?? [] as $contentType)
                        <li>
                            <a href="{{ url($contentType->path()) }}" @if (str_starts_with(url()->current(), url($contentType->path()))) aria-current="page" @endif>{{ $contentType->name_plural }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    @include('theme::partials.language-switcher')</div>
</header>
