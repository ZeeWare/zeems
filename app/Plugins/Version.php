<?php

namespace App\Plugins;

/**
 * Version constraints in plugin.json: ">=0.1", "^1.2", "~1.2", "1.*",
 * "<2.0", an exact "1.2.3", and several of them separated by spaces or
 * commas (all must hold) or "||" (one must hold).
 */
final class Version
{
    public static function satisfies(string $version, string $constraint): bool
    {
        $version = self::normalize($version);

        foreach (preg_split('/\s*\|\|\s*/', trim($constraint)) as $alternative) {
            $parts = preg_split('/[\s,]+/', trim($alternative), -1, PREG_SPLIT_NO_EMPTY);

            if ($parts && array_reduce($parts, fn ($ok, $part) => $ok && self::check($version, $part), true)) {
                return true;
            }
        }

        return false;
    }

    private static function check(string $version, string $part): bool
    {
        if ($part === '*') {
            return true;
        }

        if ($part[0] === '^' || $part[0] === '~') {
            $base = self::normalize(substr($part, 1));
            [$major, $minor] = array_map('intval', explode('.', $base));
            $upper = match (true) {
                $part[0] === '~' => $major.'.'.($minor + 1).'.0',
                $major > 0 => ($major + 1).'.0.0',
                default => '0.'.($minor + 1).'.0',
            };

            return version_compare($version, $base, '>=') && version_compare($version, $upper, '<');
        }

        if (preg_match('/^(>=|<=|>|<|!=|==|=)?\s*v?([0-9][0-9.*x]*)/i', $part, $m) !== 1) {
            return false;
        }

        $operator = $m[1] ?: '=';
        $target = $m[2];

        if (str_contains($target, '*') || str_contains(strtolower($target), 'x')) {
            $prefix = rtrim(preg_replace('/[*x].*$/i', '', $target), '.');

            return $prefix === '' || str_starts_with($version.'.', $prefix.'.');
        }

        return version_compare($version, self::normalize($target), match ($operator) {
            '=', '==' => '==',
            default => $operator,
        });
    }

    /** "0.1.0-dev" counts as 0.1.0, so a development build satisfies ">=0.1". */
    private static function normalize(string $version): string
    {
        $version = ltrim(trim($version), 'vV');
        $version = preg_replace('/[-+].*$/', '', $version);
        $parts = array_pad(explode('.', $version), 3, '0');

        return implode('.', array_slice($parts, 0, 3));
    }
}
