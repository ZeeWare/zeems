<?php

namespace App\Analytics;

use App\Languages\Language;
use App\Languages\Languages;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The numbers from Search Console for the statistics page and the editor:
 * clicks, impressions, click rate and position in Google's results, the
 * searches and pages behind them, and the "opportunities": searches where a
 * page is shown often but not near the top, or seldom clicked.
 *
 * Search Console's numbers arrive with a delay of two to three days, so the
 * periods end three days ago. Results are cached for an hour.
 */
class SearchConsoleReports
{
    public const CACHE_MINUTES = 60;

    /** Search Console lags behind by this many days. */
    public const DELAY_DAYS = 2;

    private const ERROR_SECONDS = 300;

    public function __construct(private readonly SearchConsoleClient $client) {}

    /** The period, ending when Search Console's numbers do. */
    public static function range(int $days): DateRange
    {
        return new DateRange($days, CarbonImmutable::today(config('app.timezone'))->subDays(self::DELAY_DAYS));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws Ga4Exception
     */
    public function overview(int $days, bool $fresh = false, ?Language $language = null): array
    {
        $range = self::range($days);

        return $this->cached('overview.'.$range->key().($language ? '.'.$language->code : ''), $fresh, function () use ($range, $language) {
            $filter = $language ? self::languageFilter($language) : [];
            $query = fn (DateRange $r, array $body, bool $previous = false) => $this->client->query($body + $filter + [
                'startDate' => ($previous ? $r->previousStart : $r->start)->toDateString(),
                'endDate' => ($previous ? $r->previousEnd : $r->end)->toDateString(),
                'dataState' => 'final',
            ]);

            $current = $query($range, [])[0] ?? null;
            $previous = $query($range, [], true)[0] ?? null;
            $daily = $query($range, ['dimensions' => ['date'], 'rowLimit' => 1000]);
            $dailyBefore = $query($range, ['dimensions' => ['date'], 'rowLimit' => 1000], true);
            $queries = $query($range, ['dimensions' => ['query'], 'rowLimit' => 10]);
            $pages = $query($range, ['dimensions' => ['page'], 'rowLimit' => 10]);
            $pairs = $query($range, ['dimensions' => ['page', 'query'], 'rowLimit' => 500]);

            return [
                'range' => ['days' => $range->days, 'start' => $range->start->toDateString(), 'end' => $range->end->toDateString()],
                'totals' => self::totals($current, $previous),
                'daily' => self::daily($daily, $dailyBefore, $range),
                'queries' => array_map(fn ($row) => ['query' => $row['keys'][0]] + self::metrics($row), $queries),
                'pages' => array_map(fn ($row) => ['url' => $row['keys'][0], 'site' => SiteAddress::find($row['keys'][0])] + self::metrics($row), $pages),
                'opportunities' => self::opportunities($pairs),
                'fetched_at' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * One page's last 28 days: its numbers, the 28 days before, and the
     * searches it was shown for.
     *
     * @return array<string, mixed>
     *
     * @throws Ga4Exception
     */
    public function forPage(string $url, bool $fresh = false): array
    {
        $range = self::range(28);

        return $this->cached('page.'.$range->key().'.'.sha1($url), $fresh, function () use ($range, $url) {
            $filter = ['dimensionFilterGroups' => [['filters' => [['dimension' => 'page', 'operator' => 'equals', 'expression' => $url]]]]];
            $dates = fn (bool $previous) => [
                'startDate' => ($previous ? $range->previousStart : $range->start)->toDateString(),
                'endDate' => ($previous ? $range->previousEnd : $range->end)->toDateString(),
            ];

            return [
                'url' => $url,
                'range' => ['days' => 28, 'start' => $range->start->toDateString(), 'end' => $range->end->toDateString()],
                'totals' => self::totals(
                    $this->client->query($filter + $dates(false))[0] ?? null,
                    $this->client->query($filter + $dates(true))[0] ?? null,
                ),
                'queries' => array_map(
                    fn ($row) => ['query' => $row['keys'][0]] + self::metrics($row),
                    $this->client->query($filter + $dates(false) + ['dimensions' => ['query'], 'rowLimit' => 10]),
                ),
            ];
        });
    }

    public function forget(int $days): void
    {
        $range = self::range($days);

        foreach (['', ...array_map(fn ($code) => '.'.$code, array_keys(Languages::all()))] as $suffix) {
            Cache::forget($this->key('overview.'.$range->key().$suffix));
            Cache::forget($this->key('overview.'.$range->key().$suffix).'.error');
        }
    }

    /**
     * A Search Console filter for one language's pages: those under its
     * prefix or on its own domain, or for the main language, those under no
     * other language's.
     *
     * @return array{dimensionFilterGroups?: list<array<string, mixed>>}
     */
    public static function languageFilter(Language $language): array
    {
        $under = fn (Language $l) => '^'.preg_quote($l->url('/'), null).'(/|$)';

        if ($language->hasPrefix || $language->domain) {
            $filters = [['dimension' => 'page', 'operator' => 'includingRegex', 'expression' => $under($language)]];
        } else {
            $filters = array_values(array_map(
                fn (Language $l) => ['dimension' => 'page', 'operator' => 'excludingRegex', 'expression' => $under($l)],
                array_filter(Languages::all(), fn (Language $l) => $l->hasPrefix || $l->domain),
            ));
        }

        return $filters === [] ? [] : ['dimensionFilterGroups' => [['groupType' => 'and', 'filters' => $filters]]];
    }

    /** @return array{clicks: int, impressions: int, ctr: float, position: float} */
    private static function metrics(?array $row): array
    {
        return [
            'clicks' => (int) ($row['clicks'] ?? 0),
            'impressions' => (int) ($row['impressions'] ?? 0),
            'ctr' => (float) ($row['ctr'] ?? 0),
            'position' => round((float) ($row['position'] ?? 0), 1),
        ];
    }

    /** Each number now and before, with the change. A lower position is better. */
    private static function totals(?array $current, ?array $previous): array
    {
        $now = self::metrics($current);
        $before = self::metrics($previous);
        $totals = [];

        foreach ($now as $metric => $value) {
            $old = $before[$metric];
            $totals[$metric] = [
                'value' => $value,
                'previous' => $old,
                // In percent, as for GA4.
                'change' => $previous !== null && $old > 0 ? ($value - $old) / $old * 100 : null,
            ];
        }

        return $totals;
    }

    /** Clicks per day, for the chart: the same shape as GA4's visitors per day. */
    private static function daily(array $rows, array $before, DateRange $range): array
    {
        $clicks = array_column(array_map(fn ($r) => ['date' => $r['keys'][0], 'clicks' => (int) $r['clicks']], $rows), 'clicks', 'date');
        $previous = array_column(array_map(fn ($r) => ['date' => $r['keys'][0], 'clicks' => (int) $r['clicks']], $before), 'clicks', 'date');
        $days = [];

        for ($i = 0; $i < $range->days; $i++) {
            $date = $range->start->addDays($i)->toDateString();
            $previousDate = $range->previousStart->addDays($i)->toDateString();
            $days[] = ['date' => $date, 'previous_date' => $previousDate, 'users' => $clicks[$date] ?? 0, 'previous' => $previous[$previousDate] ?? 0];
        }

        return $days;
    }

    /**
     * Searches where a page is seen but not chosen: shown at least 20 times,
     * on page one's lower half or page two (position 4–20), most shown first.
     * Better titles and descriptions, or more about the subject, can move them up.
     *
     * @return list<array{url: string, query: string, site: ?array, clicks: int, impressions: int, ctr: float, position: float}>
     */
    private static function opportunities(array $rows): array
    {
        $found = [];

        foreach ($rows as $row) {
            $metrics = self::metrics($row);

            if ($metrics['impressions'] >= 20 && $metrics['position'] >= 4 && $metrics['position'] <= 20) {
                $found[] = ['url' => $row['keys'][0], 'query' => $row['keys'][1], 'site' => SiteAddress::find($row['keys'][0])] + $metrics;
            }
        }

        usort($found, fn ($a, $b) => $b['impressions'] <=> $a['impressions']);

        return array_slice($found, 0, 10);
    }

    private function cached(string $name, bool $fresh, callable $fetch): array
    {
        $key = $this->key($name);

        if ($fresh) {
            Cache::forget($key);
            Cache::forget($key.'.error');
        } elseif ($error = Cache::get($key.'.error')) {
            throw new Ga4Exception($error);
        }

        try {
            return Cache::remember($key, self::CACHE_MINUTES * 60, $fetch);
        } catch (Ga4Exception $e) {
            Cache::put($key.'.error', $e->getMessage(), self::ERROR_SECONDS);

            throw $e;
        }
    }

    private function key(string $name): string
    {
        return 'zeems.gsc.'.sha1($this->client->property).'.'.$name;
    }
}
