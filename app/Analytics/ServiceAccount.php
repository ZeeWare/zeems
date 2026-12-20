<?php

namespace App\Analytics;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * A Google Cloud service account key (the JSON file from the Cloud console).
 * ZeeMS signs its own token requests with it, so no Google SDK is needed.
 */
final class ServiceAccount
{
    private function __construct(
        public readonly string $email,
        private readonly string $privateKey,
    ) {}

    /** @throws InvalidArgumentException with a message for the site owner */
    public static function fromJson(string $json): self
    {
        $data = json_decode(trim($json), true);

        if (! is_array($data) || ($data['type'] ?? null) !== 'service_account') {
            throw new InvalidArgumentException(__('admin.analytics.errors.not_a_key'));
        }

        $email = (string) ($data['client_email'] ?? '');
        $key = (string) ($data['private_key'] ?? '');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! openssl_pkey_get_private($key)) {
            throw new InvalidArgumentException(__('admin.analytics.errors.not_a_key'));
        }

        return new self($email, $key);
    }

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** The key saved in Settings (for GA4 and Search Console), if it can be read. */
    public static function fromSettings(): ?self
    {
        $credentials = Setting::get('ga4.credentials');

        if (! is_string($credentials)) {
            return null;
        }

        try {
            return self::fromJson(Crypt::decryptString($credentials));
        } catch (Throwable) {
            return null; // A key saved under another APP_KEY, for example.
        }
    }

    /**
     * An access token for a scope, reused until shortly before it expires.
     *
     * @throws Ga4Exception
     */
    public function token(string $scope): string
    {
        $key = 'zeems.google.token.'.sha1($this->email.' '.$scope);

        if ($token = Cache::get($key)) {
            return $token;
        }

        try {
            $response = Http::timeout(15)->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->assertion($scope, self::TOKEN_URL, time()),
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

    /** A signed JWT that Google exchanges for an access token. */
    public function assertion(string $scope, string $audience, int $now): string
    {
        $encode = fn (array $part) => self::base64url(json_encode($part, JSON_UNESCAPED_SLASHES));

        $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
            'iss' => $this->email,
            'scope' => $scope,
            'aud' => $audience,
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        if (! openssl_sign($unsigned, $signature, $this->privateKey, OPENSSL_ALGO_SHA256)) {
            throw new Ga4Exception(__('admin.analytics.errors.not_a_key'));
        }

        return $unsigned.'.'.self::base64url($signature);
    }

    private static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
