<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Event;
use Carbon\CarbonImmutable;

/**
 * Event times in the coast's time (America/Chicago): all-day bounds, the
 * estimated end, and the labels pages show. Stored times are UTC.
 */
final class EventTimes
{
    public const int ESTIMATED_HOURS = 2;

    /**
     * Local 00:00:00 of the first day to 23:59:59 of the last, as UTC.
     *
     * @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}
     */
    public static function allDay(CarbonImmutable $localDate, ?CarbonImmutable $localLastDate = null): array
    {
        $zone = self::zone();
        $first = CarbonImmutable::parse($localDate->format('Y-m-d'), $zone)->startOfDay();
        $last = CarbonImmutable::parse(($localLastDate ?? $localDate)->format('Y-m-d'), $zone)->endOfDay()->startOfSecond();

        return ['starts_at' => $first->utc(), 'ends_at' => $last->utc()];
    }

    /**
     * The given end, or 2 hours after the start when it is missing or not
     * after the start.
     *
     * @return array{ends_at: CarbonImmutable, end_is_estimated: bool}
     */
    public static function endOrEstimate(CarbonImmutable $startsAt, ?CarbonImmutable $endsAt): array
    {
        if ($endsAt !== null && $endsAt->greaterThan($startsAt)) {
            return ['ends_at' => $endsAt, 'end_is_estimated' => false];
        }

        return ['ends_at' => $startsAt->addHours(self::ESTIMATED_HOURS), 'end_is_estimated' => true];
    }

    /**
     * "Sun, Jan 10 · 7:00 PM – 9:00 PM", "Thu, Apr 22 – Sun, Apr 25 · All
     * day"; an estimated end is left out.
     */
    public static function label(Event $event): string
    {
        $start = $event->starts_at->setTimezone(self::zone());
        $end = $event->ends_at->setTimezone(self::zone());

        if ($event->is_all_day) {
            $days = $start->isSameDay($end) ? $start->format('D, M j') : $start->format('D, M j').' – '.$end->format('D, M j');

            return $days.($event->time_tba ? ' · Time TBA' : ' · All day');
        }

        $label = $start->format('D, M j').' · '.$start->format('g:i A');

        if ($event->end_is_estimated) {
            return $label;
        }

        return $label.' – '.($start->isSameDay($end) ? $end->format('g:i A') : $end->format('D, M j').' · '.$end->format('g:i A'));
    }

    /**
     * "Saturday, January 9".
     */
    public static function dayHeading(CarbonImmutable $date): string
    {
        return $date->setTimezone(self::zone())->format('l, F j');
    }

    public static function zone(): string
    {
        return (string) config('lec.display_timezone');
    }
}
