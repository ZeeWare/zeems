@extends('admin.layout')

@section('title', __('admin.users.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.users.heading') }}</h1>
        <a class="btn btn-primary" href="{{ route('admin.users.create') }}">{{ __('admin.users.new') }}</a>
    </div>

    @if ($generated = session('generated'))
        <section class="card">
            <h2>{{ __('admin.users.generated_heading') }}</h2>
            <p>{{ __('admin.users.generated_text', ['email' => $generated['email']]) }}</p>
            <p><code class="generated-password mono">{{ $generated['password'] }}</code></p>
            <p class="hint">{{ __('admin.users.generated_hint') }}</p>
        </section>
    @endif

    <div class="card card-flush">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('admin.users.name') }}</th>
                    <th>{{ __('admin.users.email') }}</th>
                    <th>{{ __('admin.users.role') }}</th>
                    <th class="num">{{ __('admin.users.pages') }}</th>
                    <th>{{ __('admin.users.last_login') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td>
                            <a href="{{ route('admin.users.edit', $user) }}"><strong>{{ $user->name }}</strong></a>
                            @if ($user->is(auth()->user()))<span class="you">{{ __('admin.users.you') }}</span>@endif
                        </td>
                        <td class="muted">{{ $user->email }}</td>
                        <td><span @class(['badge', 'badge-info' => $user->isAdmin(), 'badge-ok' => ! $user->isAdmin()])>{{ $user->roleEnum()->label() }}</span></td>
                        <td class="num">{{ $user->pages_count }}</td>
                        <td class="muted">{{ $user->last_login_at?->diffForHumans() ?? __('admin.users.never') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <section class="card">
        <h2>{{ __('admin.users.roles_heading') }}</h2>
        <table class="summary">
            @foreach (\App\Auth\Role::cases() as $role)
                <tr><th>{{ $role->label() }}</th><td>{{ $role->description() }}</td></tr>
            @endforeach
        </table>
    </section>
@endsection
