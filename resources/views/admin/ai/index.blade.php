@extends('admin.layout')

@section('title', __('admin.ai.admin_heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.ai.admin_heading') }}</h1>
        <a class="btn btn-secondary" href="{{ route('admin.account.edit') }}#ai">{{ __('admin.ai.your_tokens') }}</a>
    </div>

    <section class="card card-flush card-table">
        <h2>{{ __('admin.ai.all_tokens') }}</h2>
        @if ($tokens->isEmpty())
            <p class="muted">{{ __('admin.ai.no_tokens') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('admin.ai.user') }}</th>
                        <th>{{ __('admin.ai.token_name') }}</th>
                        <th>{{ __('admin.users.role') }}</th>
                        <th>{{ __('admin.ai.last_used') }}</th>
                        <th>{{ __('admin.ai.expires') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tokens as $token)
                        <tr>
                            <td>{{ $token->user->name }}</td>
                            <td><strong>{{ $token->name }}</strong> <span class="muted mono small">{{ $token->prefix }}…</span></td>
                            <td class="muted">{{ $token->user->roleEnum()->label() }}</td>
                            <td class="muted">{{ $token->last_used_at?->diffForHumans() ?? __('admin.ai.never_used') }}</td>
                            <td @class(['muted' => ! $token->isExpired(), 'error-text' => $token->isExpired()])>
                                {{ $token->expires_at ? ($token->isExpired() ? __('admin.ai.expired') : $token->expires_at->isoFormat('LL')) : __('admin.ai.no_expiry') }}
                            </td>
                            <td class="num">
                                <form method="post" action="{{ route('admin.tokens.destroy', $token) }}" onsubmit="return confirm(@js(__('admin.ai.confirm_revoke', ['name' => $token->name])))">
                                    @csrf
                                    @method('delete')
                                    <button class="btn btn-danger btn-small" type="submit">{{ __('admin.ai.revoke') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <h2 class="grid-gap">{{ __('admin.ai.log') }}</h2>
    <form method="get" action="{{ route('admin.ai.index') }}" class="store-search">
        <select name="outcome" aria-label="{{ __('admin.ai.outcome') }}" onchange="this.form.submit()">
            <option value="">{{ __('admin.ai.all_calls') }}</option>
            <option value="changes" @selected($outcome === 'changes')>{{ __('admin.ai.only_changes') }}</option>
            @foreach (['proposed', 'denied', 'error'] as $value)
                <option value="{{ $value }}" @selected($outcome === $value)>{{ __('admin.ai.outcomes.'.$value) }}</option>
            @endforeach
        </select>
        <select name="user" aria-label="{{ __('admin.ai.user') }}" onchange="this.form.submit()">
            <option value="">{{ __('admin.ai.all_users') }}</option>
            @foreach ($users as $person)
                <option value="{{ $person->id }}" @selected($userId === $person->id)>{{ $person->name }}</option>
            @endforeach
        </select>
        <noscript><button class="btn btn-secondary" type="submit">{{ __('admin.store.search') }}</button></noscript>
    </form>

    <div class="card card-flush">
        @if ($activity->isEmpty())
            <p class="empty">{{ __('admin.ai.no_activity') }}</p>
        @else
            @include('admin.ai.activity', ['activity' => $activity, 'showUser' => true])
        @endif
    </div>
    {{ $activity->links('pagination::simple-bootstrap-5') }}
    <p class="hint">{{ __('admin.ai.log_hint') }}</p>
@endsection
