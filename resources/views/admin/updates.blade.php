@extends('admin.layout')

@section('title', __('admin.updates.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.updates.heading') }}</h1>
        @if ($method !== 'none' && ! $problem)
            <form method="post" action="{{ route('admin.updates.refresh') }}" class="store-fetched">
                @csrf
                <span class="muted small">
                    @if ($fetchedAt)
                        {{ __('admin.updates.fetched_at', ['time' => $fetchedAt->diffForHumans()]) }}
                    @endif
                </span>
                <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.updates.refresh') }}</button>
            </form>
        @endif
    </div>

    @error('updates')
        <div class="alert alert-error" role="alert" style="white-space:pre-line">{{ $message }}</div>
    @enderror

    <section class="card">
        <p style="margin-top:0">{{ __('admin.updates.current', ['version' => $current]) }}</p>

        @if ($method === 'none')
            <p class="muted" style="margin-bottom:0">{{ __('admin.updates.method.none') }}</p>
        @elseif ($problem)
            <p>{{ $problem }}</p>
            <p class="hint" style="margin-bottom:0">{!! __('admin.updates.setup_hint') !!}</p>
        @else
            @if ($error)
                <div class="alert alert-warning" role="alert">{{ $error }}</div>
            @endif

            @if ($blocked)
                <div class="alert alert-info">{{ __('admin.updates.blocked', ['version' => $blocked['release']->version, 'reason' => $blocked['reason']]) }}</div>
            @endif

            @if (! $available)
                <p class="muted" style="margin-bottom:0">{{ __('admin.updates.up_to_date') }}</p>
            @else
                @php($release = $available['release'])
                <h2 style="margin-bottom:8px">
                    {{ __('admin.updates.new_version', ['version' => $release->version]) }}
                    @if ($available['security'])
                        <span class="badge badge-fail">{{ __('admin.updates.security') }}</span>
                    @endif
                </h2>
                @if ($available['security'])
                    <div class="alert alert-error" role="alert">{{ __('admin.updates.security_hint') }}</div>
                @endif

                <h3>{{ __('admin.updates.changes') }}</h3>
                @foreach ($available['changes'] as $change)
                    <div class="store-change">
                        <strong>{{ $change->version }}</strong>
                        @if ($change->released())<span class="muted small">{{ $change->released()->isoFormat('LL') }}</span>@endif
                        @if ($change->security())<span class="badge badge-fail">{{ __('admin.updates.security') }}</span>@endif
                        <div>{!! nl2br(e($change->changelog())) !!}</div>
                    </div>
                @endforeach

                @if ($incompatible !== [])
                    <div class="alert alert-warning" role="alert">
                        <p style="margin-top:0">{{ __('admin.updates.incompatible', ['version' => $release->version]) }}</p>
                        <ul style="margin-bottom:0">
                            @foreach ($incompatible as $item)
                                <li>{{ $item['package']->type()->label() }} <strong>{{ $item['package']->name() }}</strong> {{ $item['package']->version() }}: {{ __('admin.updates.needs', ['constraint' => $item['constraint']]) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($method === 'zip')
                    @if ($obstacles !== [])
                        <div class="alert alert-error" role="alert">
                            <p style="margin-top:0">{{ __('admin.updates.cannot_update') }}</p>
                            <ul style="margin-bottom:0">
                                @foreach ($obstacles as $obstacle)<li>{{ $obstacle }}</li>@endforeach
                            </ul>
                        </div>
                    @else
                        <form method="post" action="{{ route('admin.updates.install') }}" style="margin-top:20px" onsubmit="this.querySelector('button').disabled = true; this.querySelector('.hint').hidden = false;">
                            @csrf
                            <input type="hidden" name="version" value="{{ $release->version }}">
                            <button class="btn btn-primary" type="submit">{{ __('admin.updates.install', ['version' => $release->version]) }}</button>
                            <p class="hint" hidden>{{ __('admin.updates.installing') }}</p>
                        </form>
                        <p class="hint">{{ __('admin.updates.how_it_works') }}</p>
                    @endif
                @else
                    <div class="alert alert-info">{!! __('admin.updates.how.'.$method) !!}</div>
                @endif
            @endif
        @endif
    </section>

    @if ($method === 'zip' && ! $problem)
        <form class="card" method="post" action="{{ route('admin.updates.settings') }}">
            @csrf
            @method('put')
            <h2>{{ __('admin.updates.auto_heading') }}</h2>
            <label class="checkbox">
                <input type="hidden" name="auto" value="0">
                <input type="checkbox" name="auto" value="1" @checked($auto)>
                {{ __('admin.updates.auto') }}
            </label>
            <p class="hint">{{ __('admin.updates.auto_hint') }}</p>
            <button class="btn btn-secondary" type="submit">{{ __('admin.save') }}</button>
        </form>
    @endif
@endsection
