@extends('admin.layout')

@section('title', __('admin.dashboard.heading'))

@section('content')
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex-wrap:wrap;margin-bottom:16px">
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
            <div class="chart-placeholder">{{ __('admin.dashboard.ga_hint') }}</div>
        </section>
        <section class="card">
            <h2>{{ __('admin.dashboard.seo_health') }}</h2>
            <div class="chart-placeholder">{{ __('admin.dashboard.seo_hint') }}</div>
        </section>
    </div>
@endsection
