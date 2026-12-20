@extends('admin.layout')

@section('title', __('api.admin.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('api.admin.heading') }}</h1>
        @if ($values['enabled'] && $serverEnabled)
            <a class="btn btn-secondary" href="{{ $base }}" target="_blank" rel="noopener">{{ __('api.admin.open') }}</a>
        @endif
    </div>
    <p class="muted">{{ __('api.admin.intro') }}</p>

    @unless ($serverEnabled)
        <div class="alert alert-info">{{ __('api.admin.server_off') }}</div>
    @endunless

    <form method="post" action="{{ route('admin.api.update') }}" class="settings">
        @csrf
        @method('put')

        <section class="card">
            <h2>{{ __('api.admin.access') }}</h2>
            <label class="checkbox">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $values['enabled']))>
                {{ __('api.admin.enabled') }}
            </label>
            <p class="hint">{{ __('api.admin.enabled_hint', ['url' => $base]) }}</p>
            <label class="checkbox">
                <input type="hidden" name="public" value="0">
                <input type="checkbox" name="public" value="1" @checked(old('public', $values['public']))>
                {{ __('api.admin.public') }}
            </label>
            <p class="hint">{{ __('api.admin.public_hint') }}</p>
        </section>

        <section class="card">
            <h2>{{ __('api.admin.frontend') }}</h2>
            @include('install.partials.input', ['name' => 'site_url', 'type' => 'url', 'label' => __('api.admin.site_url'), 'value' => $values['site_url'], 'hint' => __('api.admin.site_url_hint')])
            <div class="field">
                <label for="origins">{{ __('api.admin.origins') }}</label>
                <textarea id="origins" name="origins" rows="3" class="mono" placeholder="https://www.example.com">{{ old('origins', $values['origins']) }}</textarea>
                @error('origins')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('api.admin.origins_hint') }}</div>@enderror
            </div>
        </section>

        <section class="card" id="webhooks">
            <h2>{{ __('api.admin.webhooks') }}</h2>
            <div class="field">
                <label for="webhooks-field">{{ __('api.admin.webhook_urls') }}</label>
                <textarea id="webhooks-field" name="webhooks" rows="3" class="mono" placeholder="https://api.netlify.com/build_hooks/…">{{ old('webhooks', $values['webhooks']) }}</textarea>
                @error('webhooks')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('api.admin.webhooks_hint') }}</div>@enderror
            </div>
            @if ($secret)
                <p class="hint">{{ __('api.admin.secret') }} <code class="mono">{{ $secret }}</code></p>
            @endif
        </section>

        <div class="actions">
            <span></span>
            <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
        </div>
    </form>

    @if ($secret)
        <form method="post" action="{{ route('admin.api.secret') }}" class="inline-form" onsubmit="return confirm(@js(__('api.admin.confirm_secret')))">
            @csrf
            <button class="btn btn-secondary btn-small" type="submit">{{ __('api.admin.new_secret') }}</button>
        </form>
    @endif

    <section class="card" id="keys" style="margin-top:16px">
        <h2>{{ __('api.admin.keys') }}</h2>
        <p class="hint">{{ __('api.admin.keys_hint') }}</p>

        @if ($plain = session('new_key'))
            <div class="token-new">
                <p><strong>{{ __('api.admin.copy_now') }}</strong></p>
                <p><code class="generated-password mono">{{ $plain }}</code></p>
                <pre class="code-block">curl -H "Authorization: Bearer {{ $plain }}" {{ $base }}/pages</pre>
            </div>
        @endif

        @if ($keys->isNotEmpty())
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('api.admin.key_name') }}</th>
                        <th>{{ __('api.admin.created') }}</th>
                        <th>{{ __('admin.ai.last_used') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($keys as $key)
                        <tr>
                            <td><strong>{{ $key->name }}</strong> <span class="muted mono small">{{ $key->prefix }}…</span></td>
                            <td class="muted">{{ $key->created_at?->isoFormat('LL') }}@if ($key->creator) · {{ $key->creator->name }}@endif</td>
                            <td class="muted">{{ $key->last_used_at?->diffForHumans() ?? __('admin.ai.never_used') }}</td>
                            <td class="num">
                                <form method="post" action="{{ route('admin.api.keys.destroy', $key) }}" onsubmit="return confirm(@js(__('api.admin.confirm_revoke', ['name' => $key->name])))">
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

        <form method="post" action="{{ route('admin.api.keys.store') }}" class="inline-form">
            @csrf
            @include('install.partials.input', ['name' => 'key_name', 'label' => __('api.admin.key_name'), 'value' => '', 'required' => true, 'hint' => __('api.admin.key_name_hint')])
            <div class="field">
                <label>&nbsp;</label>
                <button class="btn btn-primary" type="submit">{{ __('api.admin.create_key') }}</button>
            </div>
        </form>
    </section>
@endsection
