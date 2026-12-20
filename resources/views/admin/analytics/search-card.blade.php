{{--
    How a published page or entry does in Google, in the editor's side
    column: clicks, impressions, click rate and position over 28 days, and
    the searches it was shown for. Loaded after the editor, from Search Console.
--}}
@if ($subject->exists && $subject->isPublished() && auth()->user()->can('analytics.view') && \App\Analytics\SearchConsoleClient::fromSettings())
    <section class="card search-card" data-search-card="{{ route('admin.analytics.search.page', ['url' => $subject->url()]) }}">
        <h2>{{ __('admin.analytics.search.page_heading') }}</h2>
        <p class="muted small" data-search-status>…</p>
        <div class="kpis-mini" data-search-kpis hidden></div>
        <ol class="small" data-search-queries hidden></ol>
    </section>
    <script>
    (function () {
        const card = document.querySelector('[data-search-card]');
        const t = @js([
            'clicks' => __('admin.analytics.search.clicks'),
            'impressions' => __('admin.analytics.search.impressions'),
            'ctr' => __('admin.analytics.search.ctr'),
            'position' => __('admin.analytics.search.position'),
            'none' => __('admin.analytics.search.page_none'),
            'period' => __('admin.analytics.search.page_period'),
        ]);
        const lang = document.documentElement.lang;
        const format = {
            clicks: v => v.toLocaleString(lang),
            impressions: v => v.toLocaleString(lang),
            ctr: v => (v * 100).toLocaleString(lang, { maximumFractionDigits: 1 }) + ' %',
            position: v => v.toLocaleString(lang, { maximumFractionDigits: 1 }),
        };
        fetch(card.dataset.searchCard, { headers: { Accept: 'application/json' } })
            .then(res => res.json().then(body => { if (!res.ok) throw new Error(body.error || res.status); return body; }))
            .then(body => {
                const status = card.querySelector('[data-search-status]');
                if (!body.totals.impressions.value) { status.textContent = t.none; return; }
                status.textContent = t.period;
                const kpis = card.querySelector('[data-search-kpis]');
                ['clicks', 'impressions', 'ctr', 'position'].forEach(metric => {
                    const total = body.totals[metric];
                    const box = document.createElement('div');
                    const label = document.createElement('span'); label.className = 'muted small'; label.textContent = t[metric];
                    const value = document.createElement('strong'); value.textContent = format[metric](total.value);
                    box.append(label, value);
                    if (total.change !== null) {
                        const delta = document.createElement('span'); delta.className = 'muted small';
                        delta.textContent = (total.change > 0 ? '+' : '') + Math.round(total.change) + ' %';
                        box.append(delta);
                    }
                    kpis.append(box);
                });
                kpis.hidden = false;
                const list = card.querySelector('[data-search-queries]');
                body.queries.slice(0, 5).forEach(row => {
                    const li = document.createElement('li');
                    const q = document.createElement('span'); q.textContent = row.query;
                    const n = document.createElement('span'); n.className = 'muted'; n.textContent = row.clicks + ' · ' + format.position(row.position);
                    li.append(q, n);
                    list.append(li);
                });
                list.hidden = body.queries.length === 0;
            })
            .catch(e => { card.querySelector('[data-search-status]').textContent = e.message; });
    })();
    </script>
@endif
