{{--
    Visitors per day: this period as a line, the period before as a dashed
    line. Hover (or focus and use the arrow keys) to read a day's numbers.
--}}
@php($days = $chart->days)
<figure class="viz" data-viz>
    <div class="viz-legend">
        <span><i class="viz-key viz-key-current"></i>{{ __('admin.analytics.this_period', ['days' => count($days)]) }}</span>
        <span><i class="viz-key viz-key-previous"></i>{{ __('admin.analytics.previous_period') }}</span>
    </div>
    <div class="viz-plot">
        <svg viewBox="0 0 {{ \App\Analytics\LineChart::WIDTH }} {{ \App\Analytics\LineChart::HEIGHT }}" role="img"
             aria-label="{{ $chartLabel ?? __('admin.analytics.chart_label', ['days' => count($days)]) }}" tabindex="0" data-viz-svg>
            @foreach ($chart->yTicks() as $tick)
                <line class="viz-grid" x1="{{ $chart->left() }}" x2="{{ $chart->right() }}" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}"></line>
                <text class="viz-axis" x="{{ $chart->left() - 8 }}" y="{{ $tick['y'] + 4 }}" text-anchor="end">{{ $tick['label'] }}</text>
            @endforeach
            @foreach ($chart->xTicks() as $tick)
                <text class="viz-axis" x="{{ $tick['x'] }}" y="{{ \App\Analytics\LineChart::HEIGHT - 8 }}" text-anchor="middle">{{ $tick['label'] }}</text>
            @endforeach
            <path class="viz-area" d="{{ $chart->area() }}"></path>
            <path class="viz-line viz-line-previous" d="{{ $chart->path('previous') }}"></path>
            <path class="viz-line viz-line-current" d="{{ $chart->path('users') }}"></path>
            <g class="viz-hover" hidden data-viz-hover>
                <line class="viz-crosshair" y1="12" y2="{{ $chart->baseline() }}"></line>
                <circle class="viz-dot viz-dot-previous" r="4"></circle>
                <circle class="viz-dot viz-dot-current" r="5"></circle>
            </g>
        </svg>
        <div class="viz-tooltip" hidden data-viz-tooltip></div>
    </div>
    <details class="viz-table">
        <summary>{{ __('admin.analytics.show_table') }}</summary>
        <table class="table">
            <thead><tr><th>{{ __('admin.analytics.date') }}</th><th>{{ $metricLabel ?? __('admin.analytics.users') }}</th><th>{{ __('admin.analytics.previous_period') }}</th></tr></thead>
            <tbody>
                @foreach ($days as $day)
                    <tr><td>{{ \Carbon\CarbonImmutable::parse($day['date'])->translatedFormat('D j M') }}</td><td>{{ \App\Analytics\Format::number($day['users']) }}</td><td>{{ \App\Analytics\Format::number($day['previous']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </details>
    <script type="application/json" data-viz-data>{!! json_encode([
        'x' => array_map(fn ($i) => $chart->x($i), array_keys($days)),
        'y' => array_map(fn ($d) => $chart->y($d['users']), $days),
        'py' => array_map(fn ($d) => $chart->y($d['previous']), $days),
        'labels' => array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d['date'])->translatedFormat('D j M'), $days),
        'previousLabels' => array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d['previous_date'])->translatedFormat('D j M'), $days),
        'users' => array_map(fn ($d) => \App\Analytics\Format::number($d['users']), $days),
        'previous' => array_map(fn ($d) => \App\Analytics\Format::number($d['previous']), $days),
        'width' => \App\Analytics\LineChart::WIDTH,
        'label' => $metricLabel ?? __('admin.analytics.users'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
</figure>
@once
<script>
// After the page has loaded: there can be more than one chart.
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-viz]').forEach(function (figure) {
    const svg = figure.querySelector('[data-viz-svg]');
    const hover = figure.querySelector('[data-viz-hover]');
    const tip = figure.querySelector('[data-viz-tooltip]');
    const d = JSON.parse(figure.querySelector('[data-viz-data]').textContent);
    const label = d.label;
    let index = -1;

    function show(i) {
        index = Math.max(0, Math.min(d.x.length - 1, i));
        hover.hidden = false;
        hover.querySelector('line').setAttribute('x1', d.x[index]);
        hover.querySelector('line').setAttribute('x2', d.x[index]);
        hover.querySelector('.viz-dot-current').setAttribute('cx', d.x[index]);
        hover.querySelector('.viz-dot-current').setAttribute('cy', d.y[index]);
        hover.querySelector('.viz-dot-previous').setAttribute('cx', d.x[index]);
        hover.querySelector('.viz-dot-previous').setAttribute('cy', d.py[index]);
        tip.innerHTML = '';
        const row = (cls, date, value) => {
            const p = document.createElement('div');
            p.className = 'viz-tip-row';
            const key = document.createElement('i'); key.className = 'viz-key ' + cls;
            const name = document.createElement('span'); name.textContent = date;
            const strong = document.createElement('strong'); strong.textContent = value;
            p.append(key, name, strong);
            return p;
        };
        const head = document.createElement('div'); head.className = 'viz-tip-head'; head.textContent = label;
        tip.append(head, row('viz-key-current', d.labels[index], d.users[index]), row('viz-key-previous', d.previousLabels[index], d.previous[index]));
        tip.hidden = false;
        const box = svg.getBoundingClientRect();
        const left = d.x[index] / d.width * box.width;
        tip.style.left = Math.min(Math.max(left, 90), box.width - 90) + 'px';
    }

    function hide() { hover.hidden = true; tip.hidden = true; }

    svg.addEventListener('pointermove', function (e) {
        const box = svg.getBoundingClientRect();
        const x = (e.clientX - box.left) / box.width * d.width;
        let best = 0;
        d.x.forEach((value, i) => { if (Math.abs(value - x) < Math.abs(d.x[best] - x)) best = i; });
        show(best);
    });
    svg.addEventListener('pointerleave', hide);
    svg.addEventListener('blur', hide);
    svg.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            show(index < 0 ? d.x.length - 1 : index + (e.key === 'ArrowRight' ? 1 : -1));
        }
        if (e.key === 'Escape') hide();
    });
}));
</script>
@endonce
