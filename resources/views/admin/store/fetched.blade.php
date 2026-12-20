@if (! $problem)
    <form method="post" action="{{ route('admin.store.refresh') }}" class="store-fetched">
        @csrf
        <span class="muted small">
            @if ($fetchedAt)
                {{ __('admin.store.fetched_at', ['time' => $fetchedAt->diffForHumans()]) }}
            @endif
        </span>
        <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.store.refresh') }}</button>
    </form>
@endif
