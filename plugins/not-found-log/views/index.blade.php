@extends('admin.layout')

@section('title', __('not-found-log::log.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('not-found-log::log.heading') }}</h1>
        @if ($rows->total() > 0)
            <form method="post" action="{{ route('admin.plugin.not-found-log.clear') }}" onsubmit="return confirm(@js(__('not-found-log::log.confirm_clear')))">
                @csrf
                @method('delete')
                <button class="btn btn-secondary" type="submit">{{ __('not-found-log::log.clear') }}</button>
            </form>
        @endif
    </div>

    <p class="muted">{{ __('not-found-log::log.intro') }}</p>

    @if (\App\Static\StaticSite::enabled())
        <div class="alert alert-warning">{{ __('not-found-log::log.static') }}</div>
    @endif

    @error('to_path')<div class="alert alert-error" role="alert">{{ $message }}</div>@enderror
    @error('from_path')<div class="alert alert-error" role="alert">{{ $message }}</div>@enderror

    <div class="card card-flush">
        @if ($rows->isEmpty())
            <p class="empty">{{ __('not-found-log::log.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('not-found-log::log.path') }}</th>
                        <th class="num">{{ __('not-found-log::log.hits') }}</th>
                        <th>{{ __('not-found-log::log.last_seen') }}</th>
                        <th>{{ __('not-found-log::log.redirect_to') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                <span class="mono">{{ $row->path }}</span>
                                @if ($row->referrer)<div class="muted small">{{ __('not-found-log::log.from', ['referrer' => $row->referrer]) }}</div>@endif
                            </td>
                            <td class="num">{{ number_format($row->hits, 0, ',', ' ') }}</td>
                            <td class="muted">{{ \Illuminate\Support\Carbon::parse($row->last_seen_at)->diffForHumans() }}</td>
                            <td>
                                @if (isset($redirected[$row->path]))
                                    <span class="muted">→ {{ $redirected[$row->path] }}</span>
                                @else
                                    <form method="post" action="{{ route('admin.plugin.not-found-log.redirect') }}" class="inline-form">
                                        @csrf
                                        <input type="hidden" name="from_path" value="{{ $row->path }}">
                                        <input type="text" name="to_path" placeholder="/ny-adress" aria-label="{{ __('not-found-log::log.redirect_to') }}" required>
                                        <button class="btn btn-secondary btn-small" type="submit">{{ __('not-found-log::log.redirect') }}</button>
                                    </form>
                                @endif
                            </td>
                            <td>
                                <form method="post" action="{{ route('admin.plugin.not-found-log.destroy', $row->id) }}">
                                    @csrf
                                    @method('delete')
                                    <button class="btn btn-danger btn-small" type="submit" title="{{ __('not-found-log::log.forget') }}">{{ __('not-found-log::log.forget') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    {{ $rows->links('pagination::simple-bootstrap-5') }}
@endsection
