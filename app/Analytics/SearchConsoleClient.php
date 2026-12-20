<?php

namespace App\Analytics;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * A small client for the Google Search Console API, read-only: the clicks,
 * impressions and positions in Google's results. It uses the same service
 * account as the GA4 statistics; the account must be added as a user of
 * the Search Console property.
 * https://developers.google.com/webmaster-tools/v1/searchanalytics/query
 */
class SearchConsoleClient
{
    public const API_URL = 'https://searchconsole.googleapis.com/webmasters/v3/sites/';

    public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    /** "sc-domain:example.com" (a domain property) or "https://example.com/" (a URL-prefix property). */
    public const PROPERTY_PATTERN = '~^(sc-domain:[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+|https?://[^\s/]+(/[^\s]*)?/)$~i';

    public function __construct(
        public readonly ServiceAccount $account,
        public readonly string $property,
    ) {}

    /** The client for the property and key saved in Settings, if both are there. */
    public static function fromSettings(): ?self
    {
        $property = (string) Setting::get('gsc.property', '');
        $account = ServiceAccount::fromSettings();

        return preg_match(self::PROPERTY_PATTERN, $property) && $account ? new self($account, $property) : null;
    }

    /**
     * "https://example.com" becomes "https://example.com/": URL-prefix
     * properties end with a slash.
     */
    public static function normalizeProperty(?string $property): ?string
    {
        $property = trim((string) $property);

        if ($property === '') {
            return null;
        }

        if (str_starts_with(strtolower($property), 'sc-domain:')) {
            return 'sc-domain:'.strtolower(substr($property, 10));
        }

        return rtrim($property, '/').'/';
    }

    /**
     * One Search Analytics query.
     *
     * @param  array<string, mixed>  $body
     * @return list<array{keys?: list<string>, clicks: float, impressions: float, ctr: float, position: float}>
     *
     * @throws Ga4Exception
     */
    public function query(array $body): array
    {
        try {
            $response = Http::timeout(20)->withToken($this->account->token(self::SCOPE))->acceptJson()
                ->post(self::API_URL.rawurlencode($this->property).'/searchAnalytics/query', $body);
        } catch (ConnectionException) {
            throw new Ga4Exception(__('admin.analytics.errors.network'));
        }

        if ($response->successful()) {
            return (array) ($response->json('rows') ?? []);
        }

        throw new Ga4Exception($this->explain($response));
    }

    private function explain(Response $response): string
    {
        $error = (array) $response->json('error', []);
        $status = $error['status'] ?? '';
        $message = (string) ($error['message'] ?? '');
        $reasons = array_column((array) ($error['details'] ?? []), 'reason');

        return match (true) {
            in_array('SERVICE_DISABLED', $reasons, true) || str_contains($message, 'has not been used in project') => __('admin.analytics.search.errors.api_disabled'),
            $status === 'PERMISSION_DENIED' || $response->status() === 403 => __('admin.analytics.search.errors.permission', ['email' => $this->account->email, 'property' => $this->property]),
            $status === 'NOT_FOUND', $response->status() === 404 => __('admin.analytics.search.errors.property', ['property' => $this->property]),
            $status === 'RESOURCE_EXHAUSTED' => __('admin.analytics.errors.quota'),
            $status === 'UNAUTHENTICATED' => __('admin.analytics.errors.key'),
            default => __('admin.analytics.errors.other', ['message' => $message ?: 'HTTP '.$response->status()]),
        };
    }
}
