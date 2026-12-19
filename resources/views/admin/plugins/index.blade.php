@extends('admin.layout')

@section('title', __('admin.plugins.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.plugins.heading') }}</h1>
        @if ($store)
            <a class="btn btn-secondary" href="{{ route('admin.store.index', ['type' => 'plugin']) }}">{{ __('admin.plugins.more') }}</a>
        @endif
    </div>

    @if ($safeMode)
        <div class="alert alert-warning">{{ __('admin.plugins.safe_mode') }}</div>
    @endif
    @error('plugin')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror

    @if (empty($plugins))
        <div class="card"><p class="muted" style="margin:0">{{ __('admin.plugins.empty') }}</p></div>
    @else
        <div class="plugin-list">
            @foreach ($plugins as $slug => $plugin)
                @php($on = in_array($slug, $enabled, true))
                <section @class(['card', 'plugin', 'plugin-on' => $on])>
                    @if ($plugin instanceof \App\Plugins\PluginException)
                        <div class="plugin-head">
                            <h2>{{ $slug }}</h2>
                            <span class="badge badge-fail">{{ __('admin.plugins.broken') }}</span>
                        </div>
                        <p class="error-text">{{ $plugin->getMessage() }}</p>
                    @else
                        @php($incompatible = $plugin->incompatibility())
                        <div class="plugin-head">
                            <h2>{{ $plugin->name() }} <span class="muted small">{{ $plugin->version() }}</span></h2>
                            @if ($on && isset($pluginErrors[$slug]))
                                <span class="badge badge-fail">{{ __('admin.plugins.status_error') }}</span>
                            @elseif ($on)
                                <span class="badge badge-ok">{{ __('admin.plugins.status_on') }}</span>
                            @else
                                <span class="badge">{{ __('admin.plugins.status_off') }}</span>
                            @endif
                        </div>
                        @if ($plugin->description())
                            <p>{{ $plugin->description() }}</p>
                        @endif
                        <p class="muted small plugin-meta">
                            @if ($plugin->author()){{ __('admin.plugins.by', ['author' => $plugin->author()]) }}@endif
                            @if ($plugin->license()) · {{ $plugin->license() }}@endif
                            @if ($plugin->homepage()) · <a href="{{ $plugin->homepage() }}" target="_blank" rel="noopener noreferrer">{{ __('admin.plugins.homepage') }}</a>@endif
                        </p>
                        @if ($incompatible)
                            <p class="error-text">{{ $incompatible }}</p>
                        @elseif ($on && isset($pluginErrors[$slug]))
                            <p class="error-text">{{ $pluginErrors[$slug] }}</p>
                        @endif

                        <div class="plugin-actions">
                            @if ($on)
                                <form method="post" action="{{ route('admin.plugins.disable', $slug) }}">
                                    @csrf
                                    <button class="btn btn-secondary" type="submit">{{ __('admin.plugins.disable') }}</button>
                                </form>
                            @else
                                <form method="post" action="{{ route('admin.plugins.enable', $slug) }}">
                                    @csrf
                                    <button class="btn btn-primary" type="submit" @disabled($incompatible)>{{ __('admin.plugins.enable') }}</button>
                                </form>
                            @endif
                            @if ($plugin->settings() !== [])
                                <a class="btn btn-secondary" href="{{ route('admin.plugins.settings', $slug) }}">{{ __('admin.plugins.settings') }}</a>
                            @endif
                            @unless ($on)
                                <form method="post" action="{{ route('admin.plugins.destroy', $slug) }}" class="push-right"
                                      onsubmit="return confirm(@js(__('admin.plugins.confirm_delete', ['name' => $plugin->name()])))">
                                    @csrf
                                    @method('delete')
                                    <button class="btn btn-danger" type="submit">{{ __('admin.plugins.delete') }}</button>
                                </form>
                            @endunless
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
    @endif

    <section class="card">
        <h2>{{ __('admin.plugins.add_heading') }}</h2>
        @if ($uploads && $writable)
            <form method="post" action="{{ route('admin.plugins.upload') }}" enctype="multipart/form-data" class="plugin-upload">
                @csrf
                <input type="file" name="plugin" accept=".zip,application/zip" required>
                <button class="btn btn-primary" type="submit">{{ __('admin.plugins.upload') }}</button>
            </form>
            <p class="hint">{{ __('admin.plugins.upload_hint') }}</p>
        @elseif (! $uploads)
            <p class="muted">{!! __('admin.plugins.uploads_off', ['folder' => '<code>'.e($directory).'</code>']) !!}</p>
        @else
            <p class="muted">{!! __('admin.plugins.not_writable', ['folder' => '<code>'.e($directory).'</code>']) !!}</p>
        @endif
        <p class="hint">{!! __('admin.plugins.warning') !!}</p>
    </section>
@endsection
