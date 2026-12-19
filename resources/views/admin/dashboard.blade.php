@extends('admin.layout')

@section('title', __('admin.dashboard.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.dashboard.welcome', ['name' => auth()->user()->name]) }}</h1>
        <span>{{ __('admin.dashboard.mode') }}: <span class="pill">{{ __('admin.modes.'.$mode) }}</span></span>
    </div>

    <section class="kpis" aria-label="Google Analytics 4">
        @foreach (['users', 'sessions', 'engagement', 'conversions'] as $kpi)
            <div class="kpi">
                <div class="label">{{ __('admin.dashboard.'.$kpi) }}</div>
                <div class="value">–</div>
            </div>
        @endforeach
    </section>

    <div class="grid-2">
        <section class="card">
            <h2>{{ __('admin.nav.analytics') }}</h2>
            <div class="chart-placeholder">
                @if ($ga4)
                    {{ __('admin.dashboard.ga_tracking', ['id' => $ga4]) }}
                @else
                    <span>{{ __('admin.dashboard.ga_hint') }}<br><a href="{{ route('admin.settings.edit') }}#analytics">{{ __('admin.dashboard.ga_setup') }}</a></span>
                @endif
            </div>
        </section>
        <section class="card">
            <h2>{{ __('admin.dashboard.seo_health') }}</h2>
            @if ($seo['discouraged'])
                <div class="alert alert-warning">{{ __('admin.dashboard.seo_discouraged') }}</div>
            @endif
            <ul class="health">
                <li><span>{{ __('admin.dashboard.seo_published') }}</span><strong>{{ $seo['published'] }}</strong></li>
                <li><span>{{ __('admin.dashboard.seo_drafts') }}</span><strong>{{ $seo['drafts'] }}</strong></li>
                <li @class(['warn' => $seo['missing_description'] > 0])><span>{{ __('admin.dashboard.seo_missing_description') }}</span><strong>{{ $seo['missing_description'] }}</strong></li>
                <li><span>{{ __('admin.dashboard.seo_noindex') }}</span><strong>{{ $seo['noindex'] }}</strong></li>
                <li @class(['warn' => $seo['missing_alt'] > 0])><span><a href="{{ route('admin.media.index', ['filter' => 'missing-alt']) }}">{{ __('admin.dashboard.seo_missing_alt') }}</a></span><strong>{{ $seo['missing_alt'] }}</strong></li>
                <li><span>{{ __('admin.dashboard.seo_redirects') }}</span><strong>{{ $seo['redirects'] }}</strong></li>
            </ul>
        </section>
    </div>
@endsection
