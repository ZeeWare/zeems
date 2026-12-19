@extends('admin.layout')

@section('title', $package->name())

@section('content')
    <p><a href="{{ route('admin.store.index', ['type' => $package->type->value]) }}">← {{ __('admin.store.back_'.$package->type->value) }}</a></p>

    @error('store')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror

    <div class="grid-2">
        <section class="card">
            <div class="store-item-head">
                @if ($package->icon())
                    <img class="store-icon" src="{{ $package->icon() }}" alt="" referrerpolicy="no-referrer">
                @else
                    <span class="store-icon store-icon-letter" aria-hidden="true">{{ mb_substr($package->name(), 0, 1) }}</span>
                @endif
                <div>
                    <h1>{{ $package->name() }}</h1>
                    <p class="muted small">
                        {{ $package->type->label() }}
                        @if ($package->author()) · {{ __('admin.plugins.by', ['author' => $package->author()]) }}@endif
                        @if ($package->verified()) · <span class="badge badge-info" title="{{ __('admin.store.verified_hint') }}">{{ __('admin.store.verified') }}</span>@endif
                    </p>
                </div>
            </div>

            <div class="store-details">{!! nl2br(e($package->details())) !!}</div>

            @if ($package->screenshots() !== [])
                <div class="store-screenshots">
                    @foreach ($package->screenshots() as $screenshot)
                        <a href="{{ $screenshot }}" target="_blank" rel="noopener noreferrer"><img src="{{ $screenshot }}" alt="{{ __('admin.store.screenshot', ['n' => $loop->iteration]) }}" loading="lazy" referrerpolicy="no-referrer"></a>
                    @endforeach
                </div>
            @endif

            <h2>{{ __('admin.store.changes') }}</h2>
            @foreach (array_slice($package->releases, 0, 10) as $item)
                <div class="store-release">
                    <h3>{{ $item->version }} @if ($item->released())<span class="muted small">{{ $item->released()->isoFormat('LL') }}</span>@endif</h3>
                    @if ($item->changelog() !== '')
                        <div class="small">{!! nl2br(e($item->changelog())) !!}</div>
                    @endif
                </div>
            @endforeach
        </section>

        <aside class="card">
            <div class="plugin-actions" style="padding-top:0">
                @include('admin.store.status', ['installer' => app(\App\Store\StoreInstaller::class)])
            </div>
            <dl class="store-facts">
                <dt>{{ __('admin.store.version') }}</dt>
                <dd>{{ $package->latest()->version }}</dd>
                @if ($installed)
                    <dt>{{ __('admin.store.installed_label') }}</dt>
                    <dd>{{ $installed->version() }}</dd>
                @endif
                @if ($package->latest()->released())
                    <dt>{{ __('admin.store.released') }}</dt>
                    <dd>{{ $package->latest()->released()->isoFormat('LL') }}</dd>
                @endif
                @php($requires = ($release ?? $package->latest())->requires())
                @if ($requires !== [])
                    <dt>{{ __('admin.store.requires') }}</dt>
                    <dd>
                        @isset($requires['zeems'])ZeeMS {{ $requires['zeems'] }}<br>@endisset
                        @isset($requires['php'])PHP {{ $requires['php'] }}<br>@endisset
                        @foreach ((array) ($requires['extensions'] ?? []) as $extension)ext-{{ $extension }}<br>@endforeach
                    </dd>
                @endif
                @if ($package->license())
                    <dt>{{ __('admin.store.license') }}</dt>
                    <dd>{{ $package->license() }}</dd>
                @endif
                @if ($package->categories() !== [])
                    <dt>{{ __('admin.store.category') }}</dt>
                    <dd>{{ implode(', ', array_map(fn ($c) => $categories[$c] ?? $c, $package->categories())) }}</dd>
                @endif
                @if ($package->homepage())
                    <dt>{{ __('admin.plugins.homepage') }}</dt>
                    <dd><a href="{{ $package->homepage() }}" target="_blank" rel="noopener noreferrer">{{ parse_url($package->homepage(), PHP_URL_HOST) }}</a></dd>
                @endif
            </dl>
            @unless ($package->verified())
                <p class="hint">{{ __('admin.store.unverified_hint') }}</p>
            @endunless
        </aside>
    </div>
@endsection
