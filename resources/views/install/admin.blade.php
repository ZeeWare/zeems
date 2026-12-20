@extends('install.layout')

@section('content')
    <h1>{{ __('installer.admin.heading') }}</h1>
    <p class="muted">{{ __('installer.admin.intro') }}</p>

    <form method="post" action="{{ route('install.admin') }}">
        @csrf
        @include('install.partials.input', ['name' => 'name', 'label' => __('installer.admin.name'), 'value' => $values['name'], 'autocomplete' => 'name', 'required' => true])
        @include('install.partials.input', ['name' => 'email', 'label' => __('installer.admin.email'), 'value' => $values['email'], 'type' => 'email', 'autocomplete' => 'email', 'required' => true])
        <div class="row">
            @include('install.partials.input', ['name' => 'password', 'label' => __('installer.admin.password'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('installer.admin.password_hint'), 'required' => true])
            @include('install.partials.input', ['name' => 'password_confirmation', 'label' => __('installer.admin.password_confirmation'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true])
        </div>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.site') }}">{{ __('installer.back') }}</a>
            <button class="btn btn-primary" type="submit">{{ __('installer.next') }}</button>
        </div>
    </form>
@endsection
