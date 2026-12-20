<nav class="tabs" aria-label="{{ __('admin.store.heading') }}">
    @foreach ($types as $tab)
        <a href="{{ route('admin.store.index', ['type' => $tab->value]) }}" @class(['active' => ($current ?? null) === $tab->value])>{{ __('admin.store.tabs.'.$tab->value) }}</a>
    @endforeach
    <a href="{{ route('admin.store.updates') }}" @class(['active' => ($current ?? null) === 'updates'])>
        {{ __('admin.store.tabs.updates') }}@if (($updates ?? 0) > 0) <span class="count count-attention">{{ $updates }}</span>@endif
    </a>
</nav>
