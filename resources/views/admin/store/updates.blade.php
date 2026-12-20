@extends('admin.layout')

@section('title', __('admin.store.updates_heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.store.heading') }}</h1>
        @include('admin.store.fetched')
    </div>

    @include('admin.store.tabs', ['current' => 'updates', 'updates' => count($updates)])

    @error('store')
        <div class="alert alert-error" role="alert" style="white-space:pre-line">{{ $message }}</div>
    @enderror

    @if ($problem)
        <div class="card">
            <p>{{ $problem }}</p>
            <p class="hint">{!! __('admin.store.setup_hint') !!}</p>
        </div>
    @else
        @if ($error)
            <div class="alert alert-warning" role="alert">{{ $error }}</div>
        @endif

        @if ($updates === [])
            <div class="card"><p class="muted" style="margin:0">{{ __('admin.store.up_to_date') }}</p></div>
        @else
            <div class="card card-flush">
                <div class="card-head" style="padding:16px 24px 0">
                    <p class="muted" style="margin:0">{{ trans_choice('admin.store.updates_count', count($updates), ['count' => count($updates)]) }}</p>
                    @if (count($updates) > 1)
                        <form method="post" action="{{ route('admin.store.update') }}">
                            @csrf
                            <input type="hidden" name="all" value="1">
                            <button class="btn btn-primary" type="submit">{{ __('admin.store.update_all') }}</button>
                        </form>
                    @endif
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('admin.store.name') }}</th>
                            <th>{{ __('admin.store.installed_label') }}</th>
                            <th>{{ __('admin.store.new_version') }}</th>
                            <th>{{ __('admin.store.changes') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($updates as $key => $update)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.store.show', [$update['type']->value, $update['slug']]) }}">{{ $update['package']->name() }}</a>
                                    <span class="muted small">{{ $update['type']->label() }}</span>
                                </td>
                                <td>{{ $update['installed']->version() }}</td>
                                <td>{{ $update['release']->version }}</td>
                                <td class="small">
                                    @foreach ($update['changes'] as $change)
                                        <div class="store-change"><strong>{{ $change->version }}</strong> {!! nl2br(e($change->changelog())) !!}</div>
                                    @endforeach
                                </td>
                                <td>
                                    <form method="post" action="{{ route('admin.store.update') }}">
                                        @csrf
                                        <input type="hidden" name="package" value="{{ $key }}">
                                        <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.store.update') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="hint">{{ __('admin.store.rollback_hint') }}</p>
        @endif
    @endif
@endsection
