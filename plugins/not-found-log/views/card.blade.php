<section class="card">
    <div class="card-head">
        <h2>{{ __('not-found-log::log.card') }}</h2>
        <a href="{{ route('admin.plugin.not-found-log.index') }}">{{ __('not-found-log::log.all') }}</a>
    </div>
    @if ($rows->isEmpty())
        <p class="muted">{{ __('not-found-log::log.card_empty') }}</p>
    @else
        <ul class="health">
            @foreach ($rows as $row)
                <li class="warn"><span class="mono">{{ $row->path }}</span><strong>{{ $row->hits }}</strong></li>
            @endforeach
        </ul>
    @endif
</section>
