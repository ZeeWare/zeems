@extends('admin.layout')

@section('title', __('admin.themes.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.themes.heading') }}</h1>
        @if ($store)
            <a class="btn btn-secondary" href="{{ route('admin.store.index', ['type' => 'theme']) }}">{{ __('admin.themes.more') }}</a>
        @endif
    </div>

    @error('theme')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror
    @if ($previewing)
        <div class="alert alert-warning">
            {{ __('admin.themes.previewing', ['name' => $themes[$previewing]->name()]) }}
            <form method="post" action="{{ route('admin.themes.preview.stop') }}" class="inline-form">
                @csrf
                <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.themes.stop_preview') }}</button>
            </form>
        </div>
    @endif

    <div class="plugin-list">
        @foreach ($themes as $slug => $theme)
            @php($on = $slug === $active)
            <section @class(['card', 'plugin', 'theme', 'plugin-on' => $on])>
                @if ($theme instanceof \App\Packages\PackageException)
                    <div class="plugin-head">
                        <h2>{{ $slug }}</h2>
                        <span class="badge badge-fail">{{ __('admin.plugins.broken') }}</span>
                    </div>
                    <p class="error-text">{{ $theme->getMessage() }}</p>
                @else
                    @php($incompatible = $theme->incompatibility())
                    <div class="theme-shot">
                        @if ($theme->screenshot())
                            <img src="{{ app(\App\Theme\ThemeManager::class)->asset($theme->screenshot(), $slug) }}" alt="" loading="lazy">
                        @else
                            <span>{{ $theme->name() }}</span>
                        @endif
                    </div>
                    <div class="plugin-head">
                        <h2>{{ $theme->name() }} <span class="muted small">{{ $theme->version() }}</span></h2>
                        @if ($on)
                            <span class="badge badge-ok">{{ __('admin.themes.active') }}</span>
                        @elseif ($slug === $previewing)
                            <span class="badge badge-warn">{{ __('admin.themes.preview_badge') }}</span>
                        @endif
                    </div>
                    @if ($theme->description())
                        <p>{{ $theme->description() }}</p>
                    @endif
                    <p class="muted small plugin-meta">
                        @if ($theme->author()){{ __('admin.plugins.by', ['author' => $theme->author()]) }}@endif
                        @if ($theme->license()) · {{ $theme->license() }}@endif
                        @if ($theme->homepage()) · <a href="{{ $theme->homepage() }}" target="_blank" rel="noopener noreferrer">{{ __('admin.plugins.homepage') }}</a>@endif
                    </p>
                    @if ($incompatible)
                        <p class="error-text">{{ $incompatible }}</p>
                    @endif

                    @if ($on)
                        <div class="plugin-actions">
                            <a class="btn btn-primary" href="{{ route('admin.themes.customize', $slug) }}">{{ __('admin.themes.customize') }}</a>
                        </div>
                    @else
                        <div class="plugin-actions">
                            <form method="post" action="{{ route('admin.themes.activate', $slug) }}">
                                @csrf
                                <button class="btn btn-primary" type="submit" @disabled($incompatible)>{{ __('admin.themes.activate') }}</button>
                            </form>
                            <form method="post" action="{{ route('admin.themes.preview', $slug) }}" target="_blank">
                                @csrf
                                <button class="btn btn-secondary" type="submit" @disabled($incompatible)>{{ __('admin.themes.preview') }}</button>
                            </form>
                            @unless ($incompatible)
                                <a class="btn btn-secondary" href="{{ route('admin.themes.customize', $slug) }}">{{ __('admin.themes.customize') }}</a>
                            @endunless
                            @if ($slug !== \App\Theme\ThemeManager::DEFAULT)
                                <form method="post" action="{{ route('admin.themes.destroy', $slug) }}" class="push-right"
                                      onsubmit="return confirm(@js(__('admin.themes.confirm_delete', ['name' => $theme->name()])))">
                                    @csrf
                                    @method('delete')
                                    <button class="btn btn-danger" type="submit">{{ __('admin.plugins.delete') }}</button>
                                </form>
                            @endif
                        </div>
                    @endif
                @endif
            </section>
        @endforeach
    </div>

    <section class="card">
        <h2>{{ __('admin.themes.add_heading') }}</h2>
        @if ($uploads && $writable)
            <form method="post" action="{{ route('admin.themes.upload') }}" enctype="multipart/form-data" class="plugin-upload">
                @csrf
                <input type="file" name="theme" accept=".zip,application/zip" required>
                <button class="btn btn-primary" type="submit">{{ __('admin.plugins.upload') }}</button>
            </form>
            <p class="hint">{{ __('admin.themes.upload_hint') }}</p>
        @elseif (! $uploads)
            <p class="muted">{!! __('admin.themes.uploads_off', ['folder' => '<code>'.e($directory).'</code>']) !!}</p>
        @else
            <p class="muted">{!! __('admin.themes.not_writable', ['folder' => '<code>'.e($directory).'</code>']) !!}</p>
        @endif
        <p class="hint">{!! __('admin.themes.warning') !!}</p>
    </section>
@endsection
