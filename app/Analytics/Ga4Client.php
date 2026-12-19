<?php

namespace App\Analytics;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * A small client for the Google Analytics Data API (v1beta), read-only.
 * https://developers.google.com/analytics/devguides/reporting/data/v1
 */
class Ga4Client
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const API_URL = 'https://analyticsdata.googleapis.com/v1beta/properties/';

    public const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    public const PROPERTY_PATTERN = '/^\d{4,20}$/';

    public function __construct(
        public readonly ServiceAccount $account,
        public readonly string $propertyId,
    ) {}

    /** The client for the property and key saved in Settings, if both are there. */
    public static function fromSettings(): ?self
    {
        $property = (string) Setting::get('ga4.property_id', '');
        $credentials = Setting::get('ga4.credentials');

        if (! preg_match(self::PROPERTY_PATTERN, $property) || ! is_string($credentials)) {
            return null;
        }

        try {
            return new self(ServiceAccount::fromJson(Crypt::decryptString($credentials)), $property);
        } catch (Throwable) {
            return null; // A key saved under another APP_KEY, for example.
        }
    }

    /**
     * Up to five reports in one request.
     *
     * @param  list<array<string, mixed>>  $requests
     * @return list<array<string, mixed>>
     */
    public function batchRunReports(array $requests): array
    {
        return $this->post(':batchRunReports', ['requests' => $requests])['reports'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public function runRealtimeReport(array $request): array
    {
        return $this->post(':runRealtimeReport', $request);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $method, array $body): array
    {
        try {
            $response = Http::timeout(15)->withToken($this->token())->acceptJson()
                ->post(self::API_URL.$this->propertyId.$method, $body);
        } catch (ConnectionException) {
            throw new Ga4Exception(__('admin.analytics.errors.network'));
        }

        if ($response->successful()) {
            return $response->json() ?? [];
        }

        throw new Ga4Exception($this->explain($response));
    }

    /** An access token, reused until shortly before it expires. */
    private function token(): string
    {
        $key = 'zeems.ga4.token.'.sha1($this->account->email);

        if ($token = Cache::get($key)) {
            return $token;
        }

        try {
            $response = Http::timeout(15)->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->account->assertion(self::SCOPE, self::TOKEN_URL, time()),
            ]);
        } catch (ConnectionException) {
            throw new Ga4Exception(__('admin.analytics.errors.network'));
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token)) {
            throw new Ga4Exception(__('admin.analytics.errors.key'));
        }

        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    private function explain(Response $response): string
    {
        $error = (array) $response->json('error', []);
        $status = $error['status'] ?? '';
        $message = (string) ($error['message'] ?? '');
        $reasons = array_column((array) ($error['details'] ?? []), 'reason');

        return match (true) {
            in_array('SERVICE_DISABLED', $reasons, true) || str_contains($message, 'has not been used in project') => __('admin.analytics.errors.api_disabled'),
            $status === 'PERMISSION_DENIED' => __('admin.analytics.errors.permission', ['email' => $this->account->email]),
            $status === 'NOT_FOUND', $status === 'INVALID_ARGUMENT' && str_contains($message, 'propert') => __('admin.analytics.errors.property', ['id' => $this->propertyId]),
            $status === 'RESOURCE_EXHAUSTED' => __('admin.analytics.errors.quota'),
            $status === 'UNAUTHENTICATED' => __('admin.analytics.errors.key'),
            default => __('admin.analytics.errors.other', ['message' => $message ?: 'HTTP '.$response->status()]),
        };
    }
}
