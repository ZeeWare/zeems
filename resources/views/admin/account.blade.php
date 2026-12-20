@extends('admin.layout')

@section('title', __('admin.account.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.account.heading') }}</h1>
        <span>{{ __('admin.users.role') }}: <span class="pill">{{ $user->roleEnum()->label() }}</span></span>
    </div>

    <form method="post" action="{{ route('admin.account.update') }}" class="settings">
        @csrf
        @method('put')

        <section class="card">
            <div class="row">
                @include('install.partials.input', ['name' => 'name', 'label' => __('admin.users.name'), 'value' => $user->name, 'required' => true, 'autocomplete' => 'name'])
                @include('install.partials.input', ['name' => 'email', 'type' => 'email', 'label' => __('admin.users.email'), 'value' => $user->email, 'required' => true, 'autocomplete' => 'email'])
            </div>
            <p class="hint">{{ $user->roleEnum()->description() }}</p>

            <div class="field">
                <label for="locale">{{ __('admin.account.locale') }}</label>
                <select id="locale" name="locale">
                    <option value="">{{ __('admin.account.locale_site', ['name' => \App\Languages\Languages::default()->name]) }}</option>
                    @foreach (config('zeems.locales') as $code => $name)
                        <option value="{{ $code }}" @selected(old('locale', $user->locale) === $code)>{{ $name }}</option>
                    @endforeach
                </select>
                <div class="hint">{{ __('admin.account.locale_hint') }}</div>
            </div>

            <h3 class="subhead">{{ __('admin.account.password_heading') }}</h3>
            <p class="hint">{{ __('admin.account.password_hint') }}</p>
            @include('install.partials.input', ['name' => 'current_password', 'type' => 'password', 'label' => __('admin.account.current_password'), 'autocomplete' => 'current-password'])
            <div class="row">
                @include('install.partials.input', ['name' => 'password', 'type' => 'password', 'label' => __('admin.users.new_password'), 'autocomplete' => 'new-password', 'hint' => __('admin.account.password_rules')])
                @include('install.partials.input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => __('admin.account.confirm_password'), 'autocomplete' => 'new-password'])
            </div>

            <div class="actions">
                <span></span>
                <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
            </div>
        </section>
    </form>

    @if ($mcp)
        @include('admin.ai.account')
    @endif
@endsection
