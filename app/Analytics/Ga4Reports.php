<?php

namespace App\Analytics;

use App\Languages\Language;
use App\Languages\Languages;
use App\Models\Page;
use Illuminate\Support\Facades\Cache;

/**
 * The reports the admin shows, fetched with two batch requests and cached
 * for a while so the Data API quota lasts.
 */
class Ga4Reports
{
    public const CACHE_MINUTES = 15;

    /** How long a failure is remembered, so a broken setup does not slow every page. */
    public const ERROR_SECONDS = 120;

    public function __construct(private readonly Ga4Client $client) {}

    /**
     * Everything for the statistics page.
     *
     * @return array<string, mixed>
     *
     * @throws Ga4Exception
     */
    public function overview(DateRange $range, bool $fresh = false, ?Language $language = null): array
    {
        $key = 'overview.'.$range->key().($language ? '.'.$language->code : '');

        return $this->cached($key, self::CACHE_MINUTES * 60, $fresh, fn () => $this->fetchOverview($range, $language));
    }

    /**
     * A GA4 filter for the pages in one language: those under its prefix, or
     * for a main language without one, those under no other language's.
     */
    public static function languageFilter(Language $language): array
    {
        $under = fn (Language $l) => ['orGroup' => ['expressions' => [
            ['filter' => ['fieldName' => 'pagePath', 'stringFilter' => ['matchType' => 'EXACT', 'value' => $l->path('/')]]],
            ['filter' => ['fieldName' => 'pagePath', 'stringFilter' => ['matchType' => 'BEGINS_WITH', 'value' => $l->path('/').'/']]],
        ]]];

        if ($language->hasPrefix) {
            return $under($language);
        }

        $others = array_filter(Languages::all(), fn (Language $l) => $l->hasPrefix);

        return $others === [] ? [] : ['notExpression' => ['orGroup' => ['expressions' => array_values(array_map($under, $others))]]];
    }

    /**
     * Views and visitors per language, from the pages' addresses.
     *
     * @return list<array{code: string, name: string, views: int, users: int}>
     */
    public static function byLanguage(array $report): array
    {
        $totals = [];

        foreach (Languages::all() as $code => $language) {
            $totals[$code] = ['code' => $code, 'name' => $language->name, 'views' => 0, 'users' => 0];
        }

        foreach (self::rows($report) as $row) {
            [$language, $rest] = Languages::split((string) $row['pagePath'], all: true);

            // With every language under a prefix, "/" and unprefixed paths belong to none.
            if ($language->hasPrefix && $rest === trim((string) $row['pagePath'], '/')) {
                continue;
            }

            $totals[$language->code]['views'] += (int) $row['screenPageViews'];
            $totals[$language->code]['users'] += (int) $row['activeUsers'];
        }

        usort($totals, fn ($a, $b) => $b['views'] <=> $a['views']);

        return array_values($totals);
    }

    /**
     * Visitors on the site in the last 30 minutes, and the pages they are on.
     *
     * @return array{users: int, pages: list<array{name: string, users: int}>, fetched_at: string}
     *
     * @throws Ga4Exception
     */
    public function realtime(bool $fresh = false): array
    {
        return $this->cached('realtime', 60, $fresh, function () {
            $report = $this->client->runRealtimeReport([
                'dimensions' => [['name' => 'unifiedScreenName']],
                'metrics' => [['name' => 'activeUsers']],
                'metricAggregations' => ['TOTAL'],
                'limit' => 5,
            ]);

            return [
                'users' => (int) ($report['totals'][0]['metricValues'][0]['value'] ?? 0),
                'pages' => array_map(fn ($row) => ['name' => $row['unifiedScreenName'], 'users' => (int) $row['activeUsers']], self::rows($report)),
                'fetched_at' => now()->toIso8601String(),
            ];
        });
    }

    public function forget(DateRange $range): void
    {
        foreach (['', ...array_map(fn ($code) => '.'.$code, array_keys(Languages::all()))] as $suffix) {
            Cache::forget($this->key('overview.'.$range->key().$suffix));
            Cache::forget($this->key('overview.'.$range->key().$suffix).'.error');
        }

        Cache::forget($this->key('realtime'));
    }

    private function cached(string $name, int $seconds, bool $fresh, callable $fetch): array
    {
        $key = $this->key($name);

        if ($fresh) {
            Cache::forget($key);
            Cache::forget($key.'.error');
        } elseif ($error = Cache::get($key.'.error')) {
            throw new Ga4Exception($error);
        }

        try {
            return Cache::remember($key, $seconds, $fetch);
        } catch (Ga4Exception $e) {
            Cache::put($key.'.error', $e->getMessage(), self::ERROR_SECONDS);

            throw $e;
        }
    }

    private function key(string $name): string
    {
        return 'zeems.ga4.'.$this->client->propertyId.'.'.$name;
    }

    private function fetchOverview(DateRange $range, ?Language $language = null): array
    {
        $current = [$range->current()];
        $filter = $language ? self::languageFilter($language) : [];
        // Every report is limited to the language's pages, when one is chosen.
        $only = fn (array $request) => $filter === [] ? $request : $request + ['dimensionFilter' => $filter];
        $top = fn (string $dimension, string $metric, int $limit, array $extra = []) => $extra + [
            'dateRanges' => $current,
            'dimensions' => [['name' => $dimension]],
            'metrics' => [['name' => $metric]],
            'orderBys' => [['metric' => ['metricName' => $metric], 'desc' => true]],
            'limit' => $limit,
        ];

        [$totals, $daily, $pages, $channels, $devices] = $this->client->batchRunReports(array_map($only, [
            [
                'dateRanges' => $range->both(),
                'metrics' => array_map(fn ($m) => ['name' => $m], [
                    'activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'userEngagementDuration', 'keyEvents',
                ]),
            ],
            [
                'dateRanges' => $range->both(),
                'dimensions' => [['name' => 'nthDay']],
                'metrics' => [['name' => 'activeUsers']],
                'limit' => 1000,
            ],
            [
                'dateRanges' => $current,
                'dimensions' => [['name' => 'pagePath']],
                'metrics' => [['name' => 'screenPageViews'], ['name' => 'activeUsers'], ['name' => 'userEngagementDuration']],
                'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
                'limit' => 10,
            ],
            $top('sessionDefaultChannelGroup', 'sessions', 8),
            $top('deviceCategory', 'activeUsers', 5),
        ])) + array_fill(0, 5, []);

        $clickFilter = ['filter' => ['fieldName' => 'eventName', 'stringFilter' => ['matchType' => 'EXACT', 'value' => 'cta_click']]];

        [$countries, $clicks, $events, $languages] = $this->client->batchRunReports([
            $only($top('country', 'activeUsers', 8)),
            [
                'dateRanges' => $current,
                'dimensions' => [['name' => 'linkText'], ['name' => 'linkUrl']],
                'metrics' => [['name' => 'eventCount']],
                'dimensionFilter' => $filter === [] ? $clickFilter : ['andGroup' => ['expressions' => [$clickFilter, $filter]]],
                'orderBys' => [['metric' => ['metricName' => 'eventCount'], 'desc' => true]],
                'limit' => 10,
            ],
            $only([
                'dateRanges' => $current,
                'dimensions' => [['name' => 'eventName']],
                'metrics' => [['name' => 'eventCount'], ['name' => 'keyEvents']],
                'orderBys' => [['metric' => ['metricName' => 'eventCount'], 'desc' => true]],
                'limit' => 10,
            ]),
            // Every page, to add them up per language.
            ...(Languages::isMultilingual() && $language === null ? [[
                'dateRanges' => $current,
                'dimensions' => [['name' => 'pagePath']],
                'metrics' => [['name' => 'screenPageViews'], ['name' => 'activeUsers']],
                'limit' => 10000,
            ]] : []),
        ]) + array_fill(0, 4, []);

        return [
            'range' => ['days' => $range->days, 'start' => $range->start->toDateString(), 'end' => $range->end->toDateString()],
            'totals' => $this->totals($totals),
            'daily' => $this->daily($daily, $range),
            'pages' => $this->pages($pages),
            'channels' => self::pairs($channels, 'sessionDefaultChannelGroup', 'sessions'),
            'devices' => self::pairs($devices, 'deviceCategory', 'activeUsers'),
            'countries' => self::pairs($countries, 'country', 'activeUsers'),
            'clicks' => array_map(fn ($row) => [
                'text' => $row['linkText'] === '(not set)' ? '' : $row['linkText'],
                'url' => $row['linkUrl'] === '(not set)' ? '' : $row['linkUrl'],
                'count' => (int) $row['eventCount'],
            ], self::rows($clicks)),
            'events' => array_map(fn ($row) => [
                'name' => $row['eventName'], 'count' => (int) $row['eventCount'], 'key' => (float) $row['keyEvents'] > 0,
            ], self::rows($events)),
            'languages' => $languages !== [] ? self::byLanguage($languages) : [],
            'language' => $language?->code,
            'fetched_at' => now()->toIso8601String(),
        ];
    }

    /** Current and previous period, with the change in percent. */
    private function totals(array $report): array
    {
        $periods = ['current' => [], 'previous' => []];

        foreach (self::rows($report) as $row) {
            $periods[$row['dateRange'] ?? 'current'] = $row;
        }

        $value = function (array $row, string $metric): float {
            if ($metric === 'engagementTime') {
                return (float) ($row['activeUsers'] ?? 0) > 0 ? (float) $row['userEngagementDuration'] / (float) $row['activeUsers'] : 0;
            }

            return (float) ($row[$metric] ?? 0);
        };

        $totals = [];

        foreach (['activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'engagementTime', 'keyEvents'] as $metric) {
            $now = $value($periods['current'], $metric);
            $before = $value($periods['previous'], $metric);
            $totals[$metric] = [
                'value' => $now,
                'previous' => $before,
                'change' => $before > 0 ? ($now - $before) / $before * 100 : null,
            ];
        }

        return $totals;
    }

    /** One row per day, with the same day of the previous period. Days without visits are zero. */
    private function daily(array $report, DateRange $range): array
    {
        $values = ['current' => [], 'previous' => []];

        foreach (self::rows($report) as $row) {
            $values[$row['dateRange'] ?? 'current'][(int) $row['nthDay']] = (int) $row['activeUsers'];
        }

        $days = [];

        for ($i = 0; $i < $range->days; $i++) {
            $days[] = [
                'date' => $range->start->addDays($i)->toDateString(),
                'previous_date' => $range->previousStart->addDays($i)->toDateString(),
                'users' => $values['current'][$i] ?? 0,
                'previous' => $values['previous'][$i] ?? 0,
            ];
        }

        return $days;
    }

    /** Top pages, matched to the site's own pages where possible. */
    private function pages(array $report): array
    {
        $rows = self::rows($report);
        // Each path's language and address within it: "/en/about" is "about" in English.
        $where = array_map(fn ($row) => Languages::split((string) $row['pagePath'], all: true), $rows);
        $known = Page::query()->whereIn('slug', array_filter(array_column($where, 1)))->get(['id', 'locale', 'title', 'slug', 'is_home'])
            ->keyBy(fn (Page $p) => $p->locale.'/'.$p->slug);
        $homes = Page::query()->where('is_home', true)->get(['id', 'locale', 'title', 'slug', 'is_home'])->keyBy('locale');

        return array_map(function ($row, $at) use ($known, $homes) {
            [$language, $slug] = $at;
            $page = $slug === '' ? ($homes[$language->code] ?? null) : $known->get($language->code.'/'.$slug);
            $users = (int) $row['activeUsers'];

            return [
                'path' => $row['pagePath'],
                'title' => $page?->title,
                'page_id' => $page?->id,
                'views' => (int) $row['screenPageViews'],
                'users' => $users,
                'engagement_time' => $users > 0 ? (float) $row['userEngagementDuration'] / $users : 0,
            ];
        }, $rows, $where);
    }

    /** @return list<array{name: string, value: int}> */
    private static function pairs(array $report, string $dimension, string $metric): array
    {
        return array_map(fn ($row) => ['name' => $row[$dimension], 'value' => (int) $row[$metric]], self::rows($report));
    }

    /**
     * A report's rows as name => value arrays.
     *
     * @return list<array<string, string>>
     */
    public static function rows(array $report): array
    {
        $dimensions = array_column($report['dimensionHeaders'] ?? [], 'name');
        $metrics = array_column($report['metricHeaders'] ?? [], 'name');

        return array_map(function ($row) use ($dimensions, $metrics) {
            $dimensionValues = array_column($row['dimensionValues'] ?? [], 'value');
            $names = $dimensions;

            // With two date ranges, rows carry a "dateRange" value at the end.
            if (count($dimensionValues) === count($names) + 1 && ! in_array('dateRange', $names, true)) {
                $names[] = 'dateRange';
            }

            $names = array_merge($names, $metrics);
            $values = array_merge($dimensionValues, array_column($row['metricValues'] ?? [], 'value'));

            return count($names) === count($values) ? array_combine($names, $values) : [];
        }, $report['rows'] ?? []);
    }
}
