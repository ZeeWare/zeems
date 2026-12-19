<?php

namespace App\Analytics;

use Carbon\CarbonImmutable;

/**
 * The last N full days (up to yesterday, as in Google Analytics), and the
 * N days before them for comparison.
 */
final class DateRange
{
    public const CHOICES = [7, 28, 90];

    public const DEFAULT = 28;

    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $end;

    public readonly CarbonImmutable $previousStart;

    public readonly CarbonImmutable $previousEnd;

    public function __construct(public readonly int $days, ?CarbonImmutable $today = null)
    {
        $today ??= CarbonImmutable::today(config('app.timezone'));
        $this->end = $today->subDay();
        $this->start = $this->end->subDays($days - 1);
        $this->previousEnd = $this->start->subDay();
        $this->previousStart = $this->previousEnd->subDays($days - 1);
    }

    public static function fromInput(mixed $days): self
    {
        return new self(in_array((int) $days, self::CHOICES, true) ? (int) $days : self::DEFAULT);
    }

    /** @return list<array{startDate: string, endDate: string, name: string}> */
    public function both(): array
    {
        return [$this->current(), [
            'startDate' => $this->previousStart->toDateString(),
            'endDate' => $this->previousEnd->toDateString(),
            'name' => 'previous',
        ]];
    }

    /** @return array{startDate: string, endDate: string, name: string} */
    public function current(): array
    {
        return ['startDate' => $this->start->toDateString(), 'endDate' => $this->end->toDateString(), 'name' => 'current'];
    }

    public function key(): string
    {
        return $this->start->toDateString().'_'.$this->days;
    }
}
