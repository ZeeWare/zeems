<?php

namespace App\Http\Controllers\Admin;

use App\Analytics\DateRange;
use App\Analytics\Ga4Client;
use App\Analytics\Ga4Exception;
use App\Analytics\Ga4Reports;
use App\Analytics\LineChart;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Seo\Analytics;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Analytics $analytics): View
    {
        $published = Page::query()->published();
        $stats = null;
        $statsError = null;

        if ($client = Ga4Client::fromSettings()) {
            try {
                $stats = (new Ga4Reports($client))->overview(new DateRange(DateRange::DEFAULT));
            } catch (Ga4Exception $e) {
                $statsError = $e->getMessage();
            }
        }

        return view('admin.dashboard', [
            'mode' => Setting::get('site.mode', 'dynamic'),
            'review' => Page::query()->where('status', Page::STATUS_REVIEW)->count(),
            'ga4' => $analytics->measurementId(),
            'reporting' => (bool) $client,
            'stats' => $stats,
            'statsError' => $statsError,
            'chart' => $stats ? new LineChart($stats['daily']) : null,
            'seo' => [
                'published' => (clone $published)->count(),
                'drafts' => Page::query()->where('status', Page::STATUS_DRAFT)->count(),
                'missing_description' => (clone $published)
                    ->where(fn ($q) => $q->whereNull('meta_description')->orWhere('meta_description', ''))->count(),
                'noindex' => (clone $published)->where('noindex', true)->count(),
                'redirects' => Redirect::query()->count(),
                'missing_alt' => Media::query()->missingAlt()->count(),
                'discouraged' => (bool) Setting::get('seo.discourage_indexing', false),
            ],
        ]);
    }
}
