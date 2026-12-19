@extends('admin.layout')

@section('title', __('admin.store.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.store.heading') }}</h1>
        @include('admin.store.fetched')
    </div>

    @include('admin.store.tabs', ['current' => $type->value])

    @error('store')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if ($requests->isNotEmpty())
        <section class="card store-requests">
            <h2>{{ __('admin.ai.requests_heading') }}</h2>
            <ul>
                @foreach ($requests as $request)
                    <li>
                        <div>
                            <strong>{{ __('admin.ai.request_'.$request->action, ['type' => \App\Packages\PackageType::from($request->type)->label(), 'slug' => $request->slug]) }}</strong>
                            <span class="muted small">{{ __('admin.ai.proposal_by', ['name' => $request->user?->name ?? '–', 'time' => $request->created_at->diffForHumans()]) }}</span>
                            @if ($request->reason)<div class="small">{{ $request->reason }}</div>@endif
                        </div>
                        <a class="small" href="{{ route('admin.store.show', [$request->type, $request->slug]) }}">{{ __('admin.store.details') }}</a>
                        <form method="post" action="{{ route('admin.store.requests.approve', $request) }}" class="push-right">
                            @csrf
                            <button class="btn btn-primary btn-small" type="submit">{{ __('admin.ai.request_approve_'.$request->action) }}</button>
                        </form>
                        <form method="post" action="{{ route('admin.store.requests.dismiss', $request) }}">
                            @csrf
                            <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.ai.dismiss') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($problem)
        <div class="card">
            <p>{{ $problem }}</p>
            <p class="hint">{!! __('admin.store.setup_hint') !!}</p>
        </div>
    @else
        @if ($error)
            <div class="alert alert-warning" role="alert">{{ $error }}</div>
        @endif

        <form method="get" action="{{ route('admin.store.index') }}" class="store-search" role="search">
            <input type="hidden" name="type" value="{{ $type->value }}">
            <input type="search" name="q" value="{{ $query }}" placeholder="{{ __('admin.store.search_'.$type->value) }}" aria-label="{{ __('admin.store.search_'.$type->value) }}">
            @if ($categories !== [])
                <select name="category" aria-label="{{ __('admin.store.category') }}" onchange="this.form.submit()">
                    <option value="">{{ __('admin.store.all_categories') }}</option>
                    @foreach ($categories as $key => $name)
                        <option value="{{ $key }}" @selected($category === $key)>{{ $name }}</option>
                    @endforeach
                </select>
            @endif
            <button class="btn btn-secondary" type="submit">{{ __('admin.store.search') }}</button>
        </form>

        @if ($packages === [])
            <div class="card"><p class="muted" style="margin:0">{{ $query !== '' || $category !== '' ? __('admin.store.no_results') : __('admin.store.empty') }}</p></div>
        @else
            <div class="plugin-list">
                @foreach ($packages as $package)
                    <section class="card plugin store-item">
                        <div class="store-item-head">
                            @if ($package->icon())
                                <img class="store-icon" src="{{ $package->icon() }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                            @else
                                <span class="store-icon store-icon-letter" aria-hidden="true">{{ mb_substr($package->name(), 0, 1) }}</span>
                            @endif
                            <div>
                                <h2><a href="{{ route('admin.store.show', [$package->type->value, $package->slug]) }}">{{ $package->name() }}</a></h2>
                                <p class="muted small">
                                    {{ $package->latest()->version }}
                                    @if ($package->author()) · {{ __('admin.plugins.by', ['author' => $package->author()]) }}@endif
                                    @if ($package->verified()) · <span class="badge badge-info" title="{{ __('admin.store.verified_hint') }}">{{ __('admin.store.verified') }}</span>@endif
                                </p>
                            </div>
                        </div>
                        @if ($package->description())
                            <p>{{ $package->description() }}</p>
                        @endif
                        <div class="plugin-actions plugin-meta">
                            @include('admin.store.status')
                            <a class="push-right small" href="{{ route('admin.store.show', [$package->type->value, $package->slug]) }}">{{ __('admin.store.details') }}</a>
                        </div>
                    </section>
                @endforeach
            </div>
        @endif

        <p class="hint">{!! __('admin.store.warning') !!}</p>
    @endif
@endsection
