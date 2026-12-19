<?php

namespace App\Analytics;

use Carbon\CarbonImmutable;

/**
 * Geometry for the visitors-per-day chart: the current period as a line, the
 * previous period as a dashed comparison line, on one y-axis that starts at 0.
 * The view draws it as inline SVG, so there is no chart library to load.
 */
final class LineChart
{
    public const WIDTH = 720;

    public const HEIGHT = 220;

    private const LEFT = 44;

    private const RIGHT = 12;

    private const TOP = 12;

    private const BOTTOM = 28;

    public readonly float $max;

    /** @param  list<array{date: string, previous_date: string, users: int, previous: int}>  $days */
    public function __construct(public readonly array $days)
    {
        $this->max = self::niceMax(max([1, ...array_column($days, 'users'), ...array_column($days, 'previous')]));
    }

    public function x(int $i): float
    {
        $count = max(1, count($this->days) - 1);

        return round(self::LEFT + $i * (self::WIDTH - self::LEFT - self::RIGHT) / $count, 1);
    }

    public function y(float $value): float
    {
        return round(self::TOP + (1 - $value / $this->max) * (self::HEIGHT - self::TOP - self::BOTTOM), 1);
    }

    public function path(string $series): string
    {
        $points = [];

        foreach ($this->days as $i => $day) {
            $points[] = ($i ? 'L' : 'M').$this->x($i).' '.$this->y($day[$series]);
        }

        return implode(' ', $points);
    }

    /** The area under the current line, for a light fill. */
    public function area(): string
    {
        return $this->path('users').' L'.$this->x(count($this->days) - 1).' '.$this->baseline().' L'.$this->x(0).' '.$this->baseline().' Z';
    }

    public function baseline(): float
    {
        return $this->y(0);
    }

    public function left(): int
    {
        return self::LEFT;
    }

    public function right(): int
    {
        return self::WIDTH - self::RIGHT;
    }

    /** @return list<array{y: float, label: string}> Four gridlines from 0 to the top. */
    public function yTicks(): array
    {
        return array_map(fn ($i) => [
            'y' => $this->y($this->max * $i / 4),
            'label' => Format::compact($this->max * $i / 4),
        ], range(0, 4));
    }

    /** @return list<array{x: float, label: string}> About six dates along the bottom. */
    public function xTicks(): array
    {
        $count = count($this->days);
        $step = max(1, (int) ceil($count / 6));
        $ticks = [];

        for ($i = 0; $i < $count; $i += $step) {
            $ticks[] = ['x' => $this->x($i), 'label' => CarbonImmutable::parse($this->days[$i]['date'])->translatedFormat('j M')];
        }

        return $ticks;
    }

    /**
     * A round top for the y-axis, so the four gridlines fall on round numbers:
     * 4 × a round step (1, 1.25, 1.5, 2, 2.5, 3, 4, 5, 6 or 8 times a power of ten).
     */
    private static function niceMax(float $value): float
    {
        $quarter = max(1, $value / 4);
        $power = 10 ** floor(log10($quarter));

        foreach ([1, 1.25, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $step) {
            // No fractions on the axis: 1.25 needs hundreds, 1.5 and 2.5 tens.
            if (($step === 1.25 && $power < 100) || (in_array($step, [1.5, 2.5], true) && $power < 10)) {
                continue;
            }
            if ($quarter <= $step * $power) {
                return 4 * $step * $power;
            }
        }

        return 40 * $power;
    }
}
