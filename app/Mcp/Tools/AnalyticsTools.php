<?php

namespace App\Mcp\Tools;

use App\Analytics\DateRange;
use App\Analytics\Ga4Client;
use App\Analytics\Ga4Exception;
use App\Analytics\Ga4Reports;
use App\Analytics\SearchConsoleClient;
use App\Analytics\SearchConsoleReports;
use App\Auth\Permission;
use App\Languages\Languages;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;

/** Google Analytics 4 and Search Console reports, as the statistics page shows them. */
final class AnalyticsTools
{
    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('analytics_report')
            ->title('Statistics')
            ->description('Google Analytics 4 for the last 7, 28 or 90 full days, compared with the days before: totals (users, sessions, views, engagement, key events), users per day, top pages, channels, devices, countries, button clicks and events.')
            ->input(['days' => ['type' => 'integer', 'enum' => DateRange::CHOICES, 'description' => 'Default 28.']])
            ->permission(Permission::ANALYTICS_VIEW)
            ->readOnly()
            ->handle(function (array $args) {
                $range = DateRange::fromInput($args['days'] ?? DateRange::DEFAULT);

                return ['from' => $range->start->toDateString(), 'to' => $range->end->toDateString()]
                    + self::call(fn (Ga4Reports $reports) => $reports->overview($range));
            }));

        $registry->add(Tool::make('analytics_realtime')
            ->title('Visitors right now')
            ->description('Visitors on the site in the last 30 minutes, and the pages they are on.')
            ->permission(Permission::ANALYTICS_VIEW)
            ->readOnly()
            ->handle(fn () => self::call(fn (Ga4Reports $reports) => $reports->realtime())));

        $registry->add(Tool::make('search_console_report')
            ->title('Google Search')
            ->description('Search Console: clicks, impressions, click rate and average position in Google\'s results for the last 7, 28 or 90 days (ending three days ago, as Search Console lags), compared with the days before; clicks per day; the top searches and pages; and "opportunities": searches where a page is shown often but in position 4–20. With "url", one page\'s last 28 days and the searches it was shown for.')
            ->input([
                'days' => ['type' => 'integer', 'enum' => DateRange::CHOICES, 'description' => 'Default 28.'],
                'url' => ['type' => 'string', 'maxLength' => 500, 'description' => 'One page\'s full address, as get_page gives it under "url".'],
                'locale' => ['type' => 'string', 'maxLength' => 12, 'description' => 'Only one language\'s pages (a code from list_languages).'],
            ])
            ->permission(Permission::ANALYTICS_VIEW)
            ->readOnly()
            ->handle(function (array $args) {
                $client = SearchConsoleClient::fromSettings() ?? throw new ToolError(__('admin.ai.errors.no_search_console'));
                $reports = new SearchConsoleReports($client);

                if (isset($args['locale'])) {
                    PageTools::checkLocale($args['locale']);
                }

                try {
                    return isset($args['url'])
                        ? $reports->forPage($args['url'])
                        : $reports->overview((int) ($args['days'] ?? DateRange::DEFAULT), language: isset($args['locale']) ? Languages::find($args['locale']) : null);
                } catch (Ga4Exception $e) {
                    throw new ToolError($e->getMessage());
                }
            }));
    }

    /** @param  callable(Ga4Reports): array  $report */
    public static function call(callable $report): array
    {
        $client = Ga4Client::fromSettings() ?? throw new ToolError(__('admin.ai.errors.no_analytics'));

        try {
            return $report(new Ga4Reports($client));
        } catch (Ga4Exception $e) {
            throw new ToolError($e->getMessage());
        }
    }
}
