<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('admin.login.heading') }} · ZeeMS</title>
    <link rel="stylesheet" href="{{ asset('zeems/zeems.css') }}">
</head>
<body>
<main class="login">
    <div class="card">
        <span class="zee-logo"><span class="zee-logo-mark" aria-hidden="true">Z</span> ZeeMS</span>
        <h1>{{ __('admin.login.heading') }}</h1>

        <form method="post" action="{{ route('admin.login') }}">
            @csrf
            @include('install.partials.input', ['name' => 'email', 'label' => __('admin.login.email'), 'type' => 'email', 'autocomplete' => 'username', 'required' => true])
            @include('install.partials.input', ['name' => 'password', 'label' => __('admin.login.password'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true])
            <label class="checkbox"><input type="checkbox" name="remember" value="1"> {{ __('admin.login.remember') }}</label>
            <div class="actions">
                <span></span>
                <button class="btn btn-primary" type="submit">{{ __('admin.login.submit') }}</button>
            </div>
        </form>
    </div>
</main>
</body>
</html>
