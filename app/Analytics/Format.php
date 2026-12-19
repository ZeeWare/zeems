<?php

namespace App\Analytics;

/** Numbers for the statistics screens, in the admin's language. */
final class Format
{
    private static function separators(): array
    {
        return app()->getLocale() === 'sv' ? [',', ' '] : ['.', ','];
    }

    public static function number(float $value, int $decimals = 0): string
    {
        [$point, $thousands] = self::separators();

        return number_format($value, $decimals, $point, $thousands);
    }

    /** 12 400 → "12,4 k" */
    public static function compact(float $value): string
    {
        [$point] = self::separators();

        foreach ([1_000_000 => 'M', 10_000 => 'k'] as $size => $suffix) {
            if ($value >= $size) {
                $short = rtrim(rtrim(number_format($value / $size, 1, $point, ''), '0'), $point);

                return $short.($suffix === 'k' ? ' k' : ' M');
            }
        }

        return self::number($value);
    }

    /** 0.634 → "63,4 %" */
    public static function percent(float $fraction): string
    {
        return self::number($fraction * 100, 1).' %';
    }

    /** 95.4 seconds → "1 min 35 s" */
    public static function duration(float $seconds): string
    {
        $seconds = (int) round($seconds);

        return $seconds >= 60 ? intdiv($seconds, 60).' min '.($seconds % 60).' s' : $seconds.' s';
    }

    /** +12.5 → "+12,5 %" */
    public static function change(?float $percent): string
    {
        if ($percent === null) {
            return '–';
        }

        return ($percent > 0 ? '+' : ($percent < 0 ? '−' : '±')).self::number(abs($percent), abs($percent) < 10 ? 1 : 0).' %';
    }

    /** A metric's value as the KPI tiles show it. */
    public static function metric(string $metric, float $value): string
    {
        return match ($metric) {
            'engagementRate' => self::percent($value),
            'engagementTime' => self::duration($value),
            default => self::compact($value),
        };
    }
}
