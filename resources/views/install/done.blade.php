@extends('install.layout')

@section('content')
    <div class="alert alert-success">✓ {{ __('installer.done.heading') }}</div>
    <h1>{{ $site['name'] }}</h1>
    <p class="muted">{{ __('installer.done.intro') }}</p>

    <div class="actions">
        <a class="btn btn-secondary" href="{{ url('/') }}">{{ __('installer.done.site') }}</a>
        <a class="btn btn-primary" href="{{ route('admin.dashboard') }}">{{ __('installer.done.admin') }}</a>
    </div>
@endsection
