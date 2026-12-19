@extends('admin.layout')

@section('title', $user->exists ? $user->name : __('admin.users.new'))

@section('content')
    <div class="page-head">
        <h1>{{ $user->exists ? $user->name : __('admin.users.new') }}</h1>
    </div>

    <form method="post" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="settings">
        @csrf
        @if ($user->exists) @method('put') @endif

        <section class="card">
            <div class="row">
                @include('install.partials.input', ['name' => 'name', 'label' => __('admin.users.name'), 'value' => $user->name, 'required' => true, 'autocomplete' => 'off'])
                @include('install.partials.input', ['name' => 'email', 'type' => 'email', 'label' => __('admin.users.email'), 'value' => $user->email, 'required' => true, 'autocomplete' => 'off'])
            </div>

            <div class="field">
                <label>{{ __('admin.users.role') }}</label>
                @php($locked = $user->exists && $user->isLastAdmin())
                <div class="options">
                    @foreach (\App\Auth\Role::cases() as $role)
                        <label class="option">
                            <input type="radio" name="role" value="{{ $role->value }}" @checked(old('role', $user->role) === $role->value) @disabled($locked && $role !== \App\Auth\Role::Admin)>
                            <strong>{{ $role->label() }}</strong>
                            <span class="hint">{{ $role->description() }}</span>
                        </label>
                    @endforeach
                </div>
                @error('role')
                    <div class="error">{{ $message }}</div>
                @else
                    @if ($locked)<div class="hint">{{ __('admin.users.last_admin') }}</div>@endif
                @enderror
            </div>

            @if (\App\Languages\Languages::isMultilingual())
                <div class="field">
                    <label>{{ __('admin.users.languages') }}</label>
                    <div class="options-inline">
                        @foreach (\App\Languages\Languages::all() as $code => $language)
                            <label class="checkbox">
                                <input type="checkbox" name="languages[]" value="{{ $code }}" @checked(in_array($code, old('languages', (array) ($user->languages ?: array_keys(\App\Languages\Languages::all()))), true))>
                                {{ $language->name }}
                            </label>
                        @endforeach
                    </div>
                    @error('languages.*')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.users.languages_hint') }}</div>@enderror
                </div>
            @endif

            @include('install.partials.input', [
                'name' => 'password',
                'type' => 'password',
                'label' => $user->exists ? __('admin.users.new_password') : __('admin.users.password'),
                'autocomplete' => 'new-password',
                'hint' => $user->exists ? __('admin.users.password_keep') : __('admin.users.password_generate'),
            ])

            <div class="actions">
                <a href="{{ route('admin.users.index') }}">{{ __('admin.users.back') }}</a>
                <button class="btn btn-primary" type="submit">{{ $user->exists ? __('admin.save') : __('admin.users.create') }}</button>
            </div>
        </section>
    </form>

    @if ($user->exists && ! $user->is(auth()->user()) && ! $user->isLastAdmin())
        <form method="post" action="{{ route('admin.users.destroy', $user) }}" class="danger-zone"
              onsubmit="return confirm(@js(__('admin.users.confirm_delete', ['name' => $user->name])))">
            @csrf
            @method('delete')
            <button class="btn btn-danger" type="submit">{{ __('admin.users.delete') }}</button>
            @if ($count = $user->pages()->count())
                <span class="hint">{{ trans_choice('admin.users.delete_pages', $count, ['count' => $count]) }}</span>
            @endif
        </form>
    @endif
@endsection
