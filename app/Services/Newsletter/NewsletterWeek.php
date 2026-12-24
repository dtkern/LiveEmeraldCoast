<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * One newsletter week, named by the Thursday it sends on, in the coast's
 * time (America/Chicago): built the Wednesday before, covering Friday,
 * Saturday and Sunday, then "next week" from Monday to the next Friday.
 * Moments come back in UTC, ready for queries on UTC columns.
 */
final readonly class NewsletterWeek
{
    private function __construct(private CarbonImmutable $thursday) {}

    /**
     * The week sending on this Thursday (its date, read in Central time).
     */
    public static function forDate(CarbonImmutable $sendsOn): self
    {
        $thursday = CarbonImmutable::parse($sendsOn->toDateString(), self::zone())->startOfDay();

        if (! $thursday->isThursday()) {
            throw new InvalidArgumentException("A newsletter week is named by a Thursday, not {$thursday->format('l')} {$thursday->toDateString()}.");
        }

        return new self($thursday);
    }

    /**
     * The week of the Thursday on or after the moment's Central date.
     */
    public static function upcoming(CarbonImmutable $now): self
    {
        $day = $now->setTimezone(self::zone())->startOfDay();

        while (! $day->isThursday()) {
            $day = $day->addDay();
        }

        return new self($day);
    }

    /**
     * The Thursday, 00:00 Central (its date is the issue's `sends_on`).
     */
    public function sendsOn(): CarbonImmutable
    {
        return $this->thursday;
    }

    /**
     * The Wednesday before, at HH:MM Central.
     */
    public function buildAt(string $hhmm): CarbonImmutable
    {
        return self::at($this->thursday->subDay(), $hhmm);
    }

    /**
     * The Thursday at HH:MM Central.
     */
    public function sendAt(string $hhmm): CarbonImmutable
    {
        return self::at($this->thursday, $hhmm);
    }

    /**
     * Until when a missed send still goes out: the Thursday at `lec.newsletter.catch_up_until`.
     */
    public function catchUpUntil(): CarbonImmutable
    {
        return self::at($this->thursday, (string) config('lec.newsletter.catch_up_until', '12:00'));
    }

    /**
     * The window's parts, each [start, end).
     *
     * @return array{friday: array{0: CarbonImmutable, 1: CarbonImmutable}, saturday: array{0: CarbonImmutable, 1: CarbonImmutable}, sunday: array{0: CarbonImmutable, 1: CarbonImmutable}, next_week: array{0: CarbonImmutable, 1: CarbonImmutable}}
     */
    public function days(): array
    {
        $day = fn (int $offset): CarbonImmutable => $this->thursday->addDays($offset)->utc();

        return [
            'friday' => [$day(1), $day(2)],
            'saturday' => [$day(2), $day(3)],
            'sunday' => [$day(3), $day(4)],
            'next_week' => [$day(4), $day(8)],
        ];
    }

    /**
     * Friday 00:00 Central.
     */
    public function windowStart(): CarbonImmutable
    {
        return $this->thursday->addDay()->utc();
    }

    /**
     * The next Friday 00:00 Central.
     */
    public function windowEnd(): CarbonImmutable
    {
        return $this->thursday->addDays(8)->utc();
    }

    private static function at(CarbonImmutable $day, string $hhmm): CarbonImmutable
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $hhmm) + [0, 0]);

        return $day->setTime($hour, $minute)->utc();
    }

    private static function zone(): string
    {
        return (string) config('lec.display_timezone');
    }
}
