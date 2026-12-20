@extends('admin.layout')

@section('title', __('admin.publish.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.publish.heading') }}</h1>
        <span>{{ __('admin.dashboard.mode') }}: <span class="pill">{{ __('admin.modes.'.($enabled ? 'static' : 'dynamic')) }}</span></span>
    </div>

    @error('build')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror
    @foreach (session('warnings', []) as $warning)
        <div class="alert alert-warning">{{ $warning }}</div>
    @endforeach

    @unless ($enabled)
        <section class="card">
            <h2>{{ __('admin.publish.dynamic_heading') }}</h2>
            <p class="muted">{{ __('admin.publish.dynamic_text') }}</p>
            @can('settings.manage')
                <a class="btn btn-secondary" href="{{ route('admin.settings.edit') }}#publishing">{{ __('admin.publish.switch') }}</a>
            @endcan
        </section>
    @else
        <div class="grid-2">
            <section class="card">
                <h2>{{ __('admin.publish.status') }}</h2>
                @if (! $lastBuild)
                    <div class="alert alert-warning">{{ __('admin.publish.never') }}</div>
                @elseif ($needsBuild)
                    <div class="alert alert-warning">{{ __('admin.publish.outdated') }}</div>
                @else
                    <div class="alert alert-success">{{ __('admin.publish.up_to_date') }}</div>
                @endif

                <table class="summary">
                    @if ($lastBuild)
                        <tr><th>{{ __('admin.publish.last_build') }}</th><td>{{ \Illuminate\Support\Carbon::parse($lastBuild['finished_at'])->diffForHumans() }}</td></tr>
                        <tr><th>{{ __('admin.publish.kind') }}</th><td>{{ ($lastBuild['incremental'] ?? false) ? __('admin.publish.kind_changes') : __('admin.publish.kind_full') }}</td></tr>
                        <tr><th>{{ ($lastBuild['incremental'] ?? false) ? __('admin.publish.pages_rendered') : __('admin.publish.pages') }}</th><td>{{ $lastBuild['pages'] }} ({{ $lastBuild['files'] }} {{ __('admin.publish.files') }}, {{ $lastBuild['seconds'] }} s)</td></tr>
                    @endif
                    <tr><th>{{ __('admin.publish.url') }}</th><td class="mono">{{ $baseUrl }}</td></tr>
                    <tr><th>{{ __('admin.publish.folder') }}</th><td class="mono">{{ $output }}</td></tr>
                </table>

                <div class="actions">
                    @if ($built && $canZip)
                        <a class="btn btn-secondary" href="{{ route('admin.publish.download') }}">{{ __('admin.publish.download') }}</a>
                    @else
                        <span></span>
                    @endif
                    <form method="post" action="{{ route('admin.publish.build') }}" class="build-form" onsubmit="this.querySelectorAll('button').forEach(b => b.disabled = true); event.submitter.textContent = @js(__('admin.publish.building'))">
                        @csrf
                        @if ($lastBuild)
                            <button class="btn btn-secondary" type="submit" name="full" value="1" title="{{ __('admin.publish.build_all_hint') }}">{{ __('admin.publish.build_all') }}</button>
                        @endif
                        <button class="btn btn-primary" type="submit">{{ __('admin.publish.build') }}</button>
                    </form>
                </div>
            </section>

            <section class="card">
                <h2>{{ __('admin.publish.hosting') }}</h2>
                <ul class="steps">
                    <li>{!! __('admin.publish.hosting_folder', ['folder' => '<code>'.e($output).'</code>']) !!}</li>
                    <li>{{ __('admin.publish.hosting_zip') }}</li>
                    <li>{{ __('admin.publish.hosting_redirects') }}</li>
                    <li>{!! __('admin.publish.hosting_cron', ['cron' => '<code>* * * * * php artisan schedule:run</code>']) !!}</li>
                </ul>
            </section>
        </div>

        @include('admin.publish.deploy')
    @endunless
@endsection
