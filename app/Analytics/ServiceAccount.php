<?php

namespace App\Analytics;

use InvalidArgumentException;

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
