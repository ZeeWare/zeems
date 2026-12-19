@extends('admin.layout')

@section('title', __('admin.analytics.heading'))

@php
    use App\Analytics\Format;
    $kpis = ['activeUsers' => 'users', 'sessions' => 'sessions', 'screenPageViews' => 'views', 'engagementRate' => 'engagement', 'engagementTime' => 'engagement_time', 'keyEvents' => 'key_events'];
    $translate = fn (string $group, string $name) => \Illuminate\Support\Facades\Lang::has("admin.analytics.$group.$name") ? __("admin.analytics.$group.$name") : $name;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('admin.analytics.heading') }}</h1>
            <div class="muted small">
                @if ($property){{ $range->start->translatedFormat('j M Y') }} – {{ $range->end->translatedFormat('j M Y') }}@endif
                @if ($data)· {{ __('admin.analytics.fetched', ['time' => \Carbon\Carbon::parse($data['fetched_at'])->timezone(config('app.timezone'))->format('H:i')]) }}@endif
            </div>
        </div>
        <div class="filters">
            <nav class="segmented" aria-label="{{ __('admin.analytics.period') }}">
                @foreach (\App\Analytics\DateRange::CHOICES as $days)
                    <a href="{{ route('admin.analytics', array_filter(['days' => $days, 'locale' => $language?->code])) }}" @if ($days === $range->days) aria-current="true" @endif>{{ __('admin.analytics.days', ['days' => $days]) }}</a>
                @endforeach
            </nav>
            <form method="post" action="{{ route('admin.analytics.refresh') }}">
                @csrf
                <input type="hidden" name="days" value="{{ $range->days }}">
                <button class="btn btn-secondary btn-small" type="submit">{{ __('admin.analytics.refresh') }}</button>
            </form>
        </div>
    </div>

    @if (\App\Languages\Languages::isMultilingual())
        <nav class="tabs" aria-label="{{ __('admin.languages.language') }}">
            <a href="{{ route('admin.analytics', ['days' => $range->days]) }}" @class(['active' => $language === null])>{{ __('admin.languages.all') }}</a>
            @foreach (\App\Languages\Languages::all() as $code => $tab)
                <a href="{{ route('admin.analytics', ['days' => $range->days, 'locale' => $code]) }}" @class(['active' => $language?->code === $code]) hreflang="{{ $code }}">{{ $tab->name }}</a>
            @endforeach
        </nav>
    @endif

    @if ($error)
        <div class="alert alert-error" role="alert">
            <strong>{{ __('admin.analytics.error_heading') }}</strong> {{ $error }}
            <div class="small">{{ __('admin.analytics.connected_as', ['email' => $account, 'property' => $property]) }} @can('settings.manage')· <a href="{{ route('admin.settings.edit') }}#statistics">{{ __('admin.analytics.check_settings') }}</a>@endcan</div>
        </div>
    @endif

    @if ($data)
        <section class="kpis kpis-6" aria-label="{{ __('admin.analytics.summary') }}">
            @foreach ($kpis as $metric => $name)
                @php($total = $data['totals'][$metric])
                <div class="kpi">
                    <div class="label">{{ __('admin.analytics.'.$name) }}</div>
                    <div class="value value-live">{{ Format::metric($metric, $total['value']) }}</div>
                    @if ($total['change'] !== null)
                        <div @class(['delta', 'delta-up' => $total['change'] > 0.05, 'delta-down' => $total['change'] < -0.05])
                             title="{{ __('admin.analytics.before', ['value' => Format::metric($metric, $total['previous'])]) }}">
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

        <div class="grid-chart">
            <section class="card">
                <h2>{{ __('admin.analytics.users_per_day') }}</h2>
                @include('admin.analytics.chart', ['chart' => $chart])
            </section>
            <section class="card realtime" data-realtime="{{ route('admin.analytics.realtime') }}">
                <h2>{{ __('admin.analytics.realtime') }}</h2>
                <div class="realtime-value" data-realtime-users>…</div>
                <div class="muted small">{{ __('admin.analytics.realtime_hint') }}</div>
                <ol class="realtime-pages" data-realtime-pages></ol>
            </section>
        </div>

        <div class="grid-2">
            <section class="card card-flush card-table">
                <h2>{{ __('admin.analytics.top_pages') }}</h2>
                @if ($data['pages'])
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('admin.analytics.page') }}</th>
                                <th class="num">{{ __('admin.analytics.views') }}</th>
                                <th class="num">{{ __('admin.analytics.users') }}</th>
                                <th class="num">{{ __('admin.analytics.time_per_user') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['pages'] as $row)
                                <tr>
                                    <td class="page-cell">
                                        @if ($row['page_id'])
                                            @can('pages.edit_any')
                                                <a href="{{ route('admin.pages.edit', $row['page_id']) }}">{{ $row['title'] }}</a>
                                            @else
                                                <span>{{ $row['title'] }}</span>
                                            @endcan
                                        @endif
                                        <span class="muted small">{{ $row['path'] }}</span>
                                    </td>
                                    <td class="num">{{ Format::number($row['views']) }}</td>
                                    <td class="num">{{ Format::number($row['users']) }}</td>
                                    <td class="num">{{ Format::duration($row['engagement_time']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="muted">{{ __('admin.analytics.no_data') }}</p>
                @endif
            </section>
            <section class="card">
                <h2>{{ __('admin.analytics.channels') }}</h2>
                <p class="muted small">{{ __('admin.analytics.sessions') }}</p>
                @include('admin.analytics.bars', ['rows' => array_map(fn ($r) => ['name' => $translate('channel_names', $r['name']), 'value' => $r['value']], $data['channels'])])
            </section>
        </div>

        <div class="grid-2 grid-even grid-gap">
            <section class="card">
                <h2>{{ __('admin.analytics.cta_clicks') }}</h2>
                <p class="muted small">{{ __('admin.analytics.cta_hint') }}</p>
                @include('admin.analytics.bars', [
                    'rows' => array_map(fn ($r) => ['name' => $r['text'] ?: $r['url'] ?: '–', 'note' => $r['text'] ? $r['url'] : null, 'value' => $r['count']], $data['clicks']),
                    'empty' => __('admin.analytics.cta_empty'),
                ])
            </section>
            <section class="card">
                <h2>{{ __('admin.analytics.events') }}</h2>
                <p class="muted small">{{ __('admin.analytics.events_hint') }}</p>
                @include('admin.analytics.bars', ['rows' => array_map(fn ($r) => ['name' => $r['name'], 'note' => $r['key'] ? __('admin.analytics.key_event') : null, 'value' => $r['count']], $data['events'])])
            </section>
        </div>

        <div class="grid-2 grid-even grid-gap">
            <section class="card">
                <h2>{{ __('admin.analytics.devices') }}</h2>
                <p class="muted small">{{ __('admin.analytics.users') }}</p>
                @include('admin.analytics.bars', ['rows' => array_map(fn ($r) => ['name' => $translate('device_names', $r['name']), 'value' => $r['value']], $data['devices'])])
            </section>
            <section class="card">
                <h2>{{ __('admin.analytics.countries') }}</h2>
                <p class="muted small">{{ __('admin.analytics.users') }}</p>
                @include('admin.analytics.bars', ['rows' => $data['countries']])
            </section>
        </div>

        @if (($data['languages'] ?? []) !== [])
            <section class="card">
                <h2>{{ __('admin.analytics.languages') }}</h2>
                <p class="muted small">{{ __('admin.analytics.views') }}</p>
                @include('admin.analytics.bars', ['rows' => array_map(fn ($r) => ['name' => $r['name'], 'value' => $r['views']], $data['languages'])])
            </section>
        @endif

        <p class="muted small footnote">{{ __('admin.analytics.footnote', ['minutes' => \App\Analytics\Ga4Reports::CACHE_MINUTES, 'property' => $property]) }}</p>

        <script>
        (function () {
            const card = document.querySelector('[data-realtime]');
            if (!card) return;
            const value = card.querySelector('[data-realtime-users]');
            const list = card.querySelector('[data-realtime-pages]');
            async function load() {
                try {
                    const res = await fetch(card.dataset.realtime, { headers: { Accept: 'application/json' } });
                    const body = await res.json();
                    if (!res.ok) throw new Error(body.error || res.status);
                    value.textContent = body.users.toLocaleString(document.documentElement.lang);
                    list.innerHTML = '';
                    body.pages.forEach(p => {
                        const li = document.createElement('li');
                        const name = document.createElement('span'); name.textContent = p.name;
                        const n = document.createElement('strong'); n.textContent = p.users;
                        li.append(name, n);
                        list.append(li);
                    });
                } catch (e) {
                    value.textContent = '–';
                }
            }
            load();
            setInterval(() => { if (!document.hidden) load(); }, 60000);
        })();
        </script>
    @endif

    @include('admin.analytics.search')
@endsection
