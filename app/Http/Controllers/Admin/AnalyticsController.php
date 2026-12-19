<?php

namespace App\Http\Controllers\Admin;

use App\Analytics\DateRange;
use App\Analytics\Ga4Client;
use App\Analytics\Ga4Exception;
use App\Analytics\Ga4Reports;
use App\Analytics\LineChart;
use App\Analytics\SearchConsoleClient;
use App\Analytics\SearchConsoleReports;
use App\Http\Controllers\Controller;
use App\Languages\Languages;
use App\Seo\Analytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Statistics from Google Analytics 4, read with the Data API.
 */
class AnalyticsController extends Controller
{
    public function index(Request $request, Analytics $analytics): View
    {
        $client = Ga4Client::fromSettings();
        $search = SearchConsoleClient::fromSettings();

        if (! $client && ! $search) {
            return view('admin.analytics.setup', ['measurementId' => $analytics->measurementId()]);
        }

        $range = DateRange::fromInput($request->query('days'));
        $data = null;
        $error = null;
        // One language's pages, on a site with several.
        $language = Languages::isMultilingual() ? Languages::find($request->query('locale')) : null;

        if ($client) {
            try {
                $data = (new Ga4Reports($client))->overview($range, language: $language);
            } catch (Ga4Exception $e) {
                $error = $e->getMessage();
            }
        }

        // Google's results, from Search Console.
        $searchData = null;
        $searchError = null;

        if ($search) {
            try {
                $searchData = (new SearchConsoleReports($search))->overview($range->days, language: $language);
            } catch (Ga4Exception $e) {
                $searchError = $e->getMessage();
            }
        }

        return view('admin.analytics.index', [
            'range' => $range,
            'language' => $language,
            'data' => $data,
            'chart' => $data ? new LineChart($data['daily']) : null,
            'error' => $error,
            'account' => $client?->account->email,
            'property' => $client?->propertyId,
            'search' => $searchData,
            'searchChart' => $searchData ? new LineChart($searchData['daily']) : null,
            'searchError' => $searchError,
            'searchProperty' => $search?->property,
            'searchAccount' => $search?->account->email,
        ]);
    }

    /** One page's or entry's numbers in Google, for the editor. */
    public function searchPage(Request $request): JsonResponse
    {
        $search = SearchConsoleClient::fromSettings();
        $url = (string) $request->query('url');

        if (! $search) {
            return response()->json(['error' => __('admin.analytics.not_connected')], 404);
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json(['error' => 'url'], 422);
        }

        try {
            return response()->json((new SearchConsoleReports($search))->forPage($url));
        } catch (Ga4Exception $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }
    }

    /** Fetches fresh numbers instead of the cached ones. */
    public function refresh(Request $request): RedirectResponse
    {
        $range = DateRange::fromInput($request->input('days'));

        if ($client = Ga4Client::fromSettings()) {
            (new Ga4Reports($client))->forget($range);
        }

        if ($search = SearchConsoleClient::fromSettings()) {
            (new SearchConsoleReports($search))->forget($range->days);
        }

        return redirect()->route('admin.analytics', ['days' => $range->days]);
    }

    public function realtime(): JsonResponse
    {
        $client = Ga4Client::fromSettings();

        if (! $client) {
            return response()->json(['error' => __('admin.analytics.not_connected')], 404);
        }

        try {
            return response()->json((new Ga4Reports($client))->realtime());
        } catch (Ga4Exception $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }
    }
}
