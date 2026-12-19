<?php

namespace App\Http\Controllers\Admin;

use App\Analytics\DateRange;
use App\Analytics\Ga4Client;
use App\Analytics\Ga4Exception;
use App\Analytics\Ga4Reports;
use App\Analytics\LineChart;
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

        if (! $client) {
            return view('admin.analytics.setup', ['measurementId' => $analytics->measurementId()]);
        }

        $range = DateRange::fromInput($request->query('days'));
        $reports = new Ga4Reports($client);
        $data = null;
        $error = null;
        // One language's pages, on a site with several.
        $language = Languages::isMultilingual() ? Languages::find($request->query('locale')) : null;

        try {
            $data = $reports->overview($range, language: $language);
        } catch (Ga4Exception $e) {
            $error = $e->getMessage();
        }

        return view('admin.analytics.index', [
            'range' => $range,
            'language' => $language,
            'data' => $data,
            'chart' => $data ? new LineChart($data['daily']) : null,
            'error' => $error,
            'account' => $client->account->email,
            'property' => $client->propertyId,
        ]);
    }

    /** Fetches fresh numbers instead of the cached ones. */
    public function refresh(Request $request): RedirectResponse
    {
        $range = DateRange::fromInput($request->input('days'));

        if ($client = Ga4Client::fromSettings()) {
            (new Ga4Reports($client))->forget($range);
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
