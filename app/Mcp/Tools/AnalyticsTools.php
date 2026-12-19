<?php

namespace App\Mcp\Tools;

use App\Analytics\DateRange;
use App\Analytics\Ga4Client;
use App\Analytics\Ga4Exception;
use App\Analytics\Ga4Reports;
use App\Auth\Permission;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Mcp\ToolError;

/** Google Analytics 4 reports, as the statistics page shows them. */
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
