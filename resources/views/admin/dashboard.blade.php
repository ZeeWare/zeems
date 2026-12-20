@extends('admin.layout')

@section('title', __('admin.dashboard.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.dashboard.welcome', ['name' => auth()->user()->name]) }}</h1>
        <span>{{ __('admin.dashboard.mode') }}: <span class="pill">{{ __('admin.modes.'.$mode) }}</span></span>
    </div>

    @can('zeems.update')
        @if ($zeemsUpdate = app(\App\Updates\CoreUpdates::class)->cached())
            <div @class(['alert', 'alert-error' => $zeemsUpdate['security'], 'alert-info' => ! $zeemsUpdate['security']]) role="status">
                {{ __($zeemsUpdate['security'] ? 'admin.updates.security_available' : 'admin.updates.available', ['version' => $zeemsUpdate['release']->version]) }}
                <a href="{{ route('admin.updates.index') }}">{{ __('admin.updates.see') }}</a>
            </div>
        @endif
    @endcan

    @if ($review > 0)
        @can('pages.publish')
            <div class="alert alert-info">
                {{ trans_choice('admin.dashboard.review', $review, ['count' => $review]) }}
                <a href="{{ route('admin.pages.index', ['filter' => 'review']) }}">{{ __('admin.dashboard.review_link') }}</a>
            </div>
        @endcan
    @endif

    <section class="kpis" aria-label="Google Analytics 4">
        @foreach (['activeUsers' => 'users', 'sessions' => 'sessions', 'engagementRate' => 'engagement', 'keyEvents' => 'conversions'] as $metric => $kpi)
            <div class="kpi">
                <div class="label">{{ __('admin.dashboard.'.$kpi) }}</div>
                @if ($stats)
                    @php($total = $stats['totals'][$metric])
                    <div class="value value-live">{{ \App\Analytics\Format::metric($metric, $total['value']) }}</div>
                    @if ($total['change'] !== null)
                        <div @class(['delta', 'delta-up' => $total['change'] > 0.05, 'delta-down' => $total['change'] < -0.05])>
                            <span aria-hidden="true">{{ $total['change'] > 0.05 ? '▲' : ($total['change'] < -0.05 ? '▼' : '■') }}</span>
                            {{ \App\Analytics\Format::change($total['change']) }}
                            <span class="visually-hidden">{{ __('admin.analytics.vs_previous') }}</span>
                        </div>
                    @endif
                @else
                    <div class="value">–</div>
                @endif
            </div>
        @endforeach
    </section>

    <div class="grid-2">
        <section class="card">
            <div class="card-head">
                <h2>{{ __('admin.analytics.users_per_day') }}</h2>
                @if ($reporting)<a href="{{ route('admin.analytics') }}">{{ __('admin.dashboard.all_stats') }}</a>@endif
            </div>
            @if ($chart)
                @include('admin.analytics.chart', ['chart' => $chart])
            @else
                <div class="chart-placeholder">
                    @if ($statsError)
                        <span>{{ $statsError }}<br><a href="{{ route('admin.analytics') }}">{{ __('admin.nav.analytics') }}</a></span>
                    @elseif ($ga4)
                        <span>{{ __('admin.dashboard.ga_tracking', ['id' => $ga4]) }}<br><a href="{{ route('admin.analytics') }}">{{ __('admin.dashboard.ga_connect') }}</a></span>
                    @else
                        <span>{{ __('admin.dashboard.ga_hint') }}@can('settings.manage')<br><a href="{{ route('admin.settings.edit') }}#analytics">{{ __('admin.dashboard.ga_setup') }}</a>@endcan</span>
                    @endif
                </div>
            @endif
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
                <li @class(['warn' => $seo['missing_alt'] > 0])><span>@can('media.upload')<a href="{{ route('admin.media.index', ['filter' => 'missing-alt']) }}">{{ __('admin.dashboard.seo_missing_alt') }}</a>@else{{ __('admin.dashboard.seo_missing_alt') }}@endcan</span><strong>{{ $seo['missing_alt'] }}</strong></li>
                <li><span>{{ __('admin.dashboard.seo_redirects') }}</span><strong>{{ $seo['redirects'] }}</strong></li>
            </ul>
        </section>
    </div>

    @php($cards = app(\App\Plugins\Hooks::class)->render('admin.dashboard'))
    @if ((string) $cards !== '')
        <div class="grid-2 grid-even plugin-cards">{{ $cards }}</div>
    @endif
@endsection
