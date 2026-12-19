{{--
    Google's results, from Search Console: clicks, impressions, click rate
    and position, clicks per day, the top searches and pages, and the
    searches where a page is shown but seldom chosen.
--}}
@php
    use App\Analytics\Format;
    $searchKpis = ['clicks' => 'clicks', 'impressions' => 'impressions', 'ctr' => 'ctr', 'position' => 'position'];
    $searchValue = fn (string $metric, float $value) => match ($metric) {
        'ctr' => Format::percent($value),
        'position' => Format::number($value, 1),
        default => Format::compact($value),
    };
    $pageCell = function (array $row) {
        $path = parse_url($row['url'], PHP_URL_PATH) ?: '/';

        return $row['site']
            ? '<a href="'.e($row['site']['admin_url']).'">'.e($row['site']['title']).'</a> <span class="muted small">'.e($path).'</span>'
            : '<span class="muted small">'.e($path).'</span>';
    };
@endphp

@if ($searchProperty ?? null)
    <h2 class="section-head" id="search">{{ __('admin.analytics.search.heading') }}</h2>
    <p class="muted small">
        @if ($search)
            {{ __('admin.analytics.search.period', [
                'start' => \Carbon\CarbonImmutable::parse($search['range']['start'])->translatedFormat('j M'),
                'end' => \Carbon\CarbonImmutable::parse($search['range']['end'])->translatedFormat('j M Y'),
            ]) }}
        @endif
        {{ __('admin.analytics.search.delay') }}
    </p>

    @if ($searchError)
        <div class="alert alert-error" role="alert">
            <strong>{{ __('admin.analytics.search.error_heading') }}</strong> {{ $searchError }}
            <div class="small">{{ __('admin.analytics.search.connected_as', ['email' => $searchAccount, 'property' => $searchProperty]) }} @can('settings.manage')· <a href="{{ route('admin.settings.edit') }}#search-console">{{ __('admin.analytics.check_settings') }}</a>@endcan</div>
        </div>
    @endif

    @if ($search)
        <section class="kpis" aria-label="{{ __('admin.analytics.search.heading') }}">
            @foreach ($searchKpis as $metric => $name)
                @php($total = $search['totals'][$metric])
                {{-- A lower position is better: going down is good news. --}}
                @php($better = $metric === 'position' ? -1 : 1)
                <div class="kpi">
                    <div class="label">{{ __('admin.analytics.search.'.$name) }}</div>
                    <div class="value value-live">{{ $searchValue($metric, $total['value']) }}</div>
                    @if ($total['change'] !== null)
                        <div @class(['delta', 'delta-up' => $better * $total['change'] > 0.05, 'delta-down' => $better * $total['change'] < -0.05])
                             title="{{ __('admin.analytics.before', ['value' => $searchValue($metric, $total['previous'])]) }}">
                            <span aria-hidden="true">{{ $total['change'] > 0.05 ? '▲' : ($total['change'] < -0.05 ? '▼' : '■') }}</span>
                            {{ Format::change($total['change']) }}
                            <span class="visually-hidden">{{ __('admin.analytics.vs_previous') }}</span>
                        </div>
                    @else
                        <div class="delta">{{ __('admin.analytics.no_comparison') }}</div>
                    @endif
                </div>
            @endforeach
        </section>

        <section class="card">
            <h2>{{ __('admin.analytics.search.clicks_per_day') }}</h2>
            @include('admin.analytics.chart', ['chart' => $searchChart, 'metricLabel' => __('admin.analytics.search.clicks'), 'chartLabel' => __('admin.analytics.search.chart_label', ['days' => $search['range']['days']])])
        </section>

        <div class="grid-2 grid-even grid-gap">
            <section class="card card-flush card-table">
                <h2>{{ __('admin.analytics.search.queries') }}</h2>
                @if ($search['queries'])
                    <table class="table">
                        <thead><tr><th>{{ __('admin.analytics.search.query') }}</th><th class="num">{{ __('admin.analytics.search.clicks') }}</th><th class="num">{{ __('admin.analytics.search.impressions') }}</th><th class="num">{{ __('admin.analytics.search.position') }}</th></tr></thead>
                        <tbody>
                            @foreach ($search['queries'] as $row)
                                <tr><td>{{ $row['query'] }}</td><td class="num">{{ Format::number($row['clicks']) }}</td><td class="num">{{ Format::number($row['impressions']) }}</td><td class="num">{{ Format::number($row['position'], 1) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="muted">{{ __('admin.analytics.no_data') }}</p>
                @endif
            </section>
            <section class="card card-flush card-table">
                <h2>{{ __('admin.analytics.search.pages') }}</h2>
                @if ($search['pages'])
                    <table class="table">
                        <thead><tr><th>{{ __('admin.analytics.page') }}</th><th class="num">{{ __('admin.analytics.search.clicks') }}</th><th class="num">{{ __('admin.analytics.search.ctr') }}</th><th class="num">{{ __('admin.analytics.search.position') }}</th></tr></thead>
                        <tbody>
                            @foreach ($search['pages'] as $row)
                                <tr><td class="page-cell">{!! $pageCell($row) !!}</td><td class="num">{{ Format::number($row['clicks']) }}</td><td class="num">{{ Format::percent($row['ctr']) }}</td><td class="num">{{ Format::number($row['position'], 1) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="muted">{{ __('admin.analytics.no_data') }}</p>
                @endif
            </section>
        </div>

        <section class="card card-flush card-table grid-gap">
            <h2>{{ __('admin.analytics.search.opportunities') }}</h2>
            <p class="muted small card-intro">{{ __('admin.analytics.search.opportunities_hint') }}</p>
            @if ($search['opportunities'])
                <table class="table">
                    <thead><tr><th>{{ __('admin.analytics.search.query') }}</th><th>{{ __('admin.analytics.page') }}</th><th class="num">{{ __('admin.analytics.search.impressions') }}</th><th class="num">{{ __('admin.analytics.search.ctr') }}</th><th class="num">{{ __('admin.analytics.search.position') }}</th></tr></thead>
                    <tbody>
                        @foreach ($search['opportunities'] as $row)
                            <tr><td>{{ $row['query'] }}</td><td class="page-cell">{!! $pageCell($row) !!}</td><td class="num">{{ Format::number($row['impressions']) }}</td><td class="num">{{ Format::percent($row['ctr']) }}</td><td class="num">{{ Format::number($row['position'], 1) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="muted card-intro">{{ __('admin.analytics.search.no_opportunities') }}</p>
            @endif
        </section>

        <p class="muted small footnote">{{ __('admin.analytics.search.footnote', ['minutes' => \App\Analytics\SearchConsoleReports::CACHE_MINUTES, 'property' => $searchProperty]) }}</p>
    @endif
@endif
