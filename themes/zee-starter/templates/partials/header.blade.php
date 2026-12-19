<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="{{ url('/') }}">{{ $site['name'] }}</a>
        @if ($navigation->count() > 1)
            <nav aria-label="Main">
                <ul>
                    @foreach ($navigation as $item)
                        <li>
                            <a href="{{ url($item->path()) }}" @if (url()->current() === url($item->path())) aria-current="page" @endif>{{ $item->title }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </div>
</header>
