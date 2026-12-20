<?php

namespace App\Store;

use App\Packages\PackageType;
use SodiumException;

/**
 * Ed25519 signatures for releases in the registry. What is signed is not
 * the zip itself but a short text naming the package, the version and the
 * zip's SHA-256, so a signature cannot be moved to another package or
 * version. Keys and signatures are base64.
 */
final class Signature
{
    public static function message(PackageType $type, string $slug, string $version, string $sha256): string
    {
        return implode("\n", ['zeems-package-v1', $type->value, $slug, $version, strtolower($sha256)]);
    }

    /**
     * What is signed for a release of ZeeMS itself. Its own first line, so a
     * signature for a plugin or theme can never pass as one for ZeeMS.
     */
    public static function coreMessage(string $version, string $sha256): string
    {
        return implode("\n", ['zeems-core-v1', $version, strtolower($sha256)]);
    }

    /** @param  list<string>  $publicKeys */
    public static function verify(string $message, string $signature, array $publicKeys): bool
    {
        $signature = base64_decode($signature, true);

        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        foreach ($publicKeys as $key) {
            $key = base64_decode($key, true);

            try {
                if ($key !== false && strlen($key) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && sodium_crypto_sign_verify_detached($signature, $message, $key)) {
                    return true;
                }
            } catch (SodiumException) {
                // An unusable key: try the next one.
            }
        }

        return false;
    }

    public static function sign(string $message, string $secretKey): string
    {
        $key = base64_decode(trim($secretKey), true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \InvalidArgumentException('The secret key is not a base64 Ed25519 secret key.');
        }

        return base64_encode(sodium_crypto_sign_detached($message, $key));
    }

    /** @return array{public: string, secret: string} */
    public static function keyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
        ];
    }

    public static function isPublicKey(string $key): bool
    {
        $raw = base64_decode($key, true);

        return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES;
    }
}
