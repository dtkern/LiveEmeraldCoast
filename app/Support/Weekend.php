<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The weekend in the coast's time: Friday 00:00 to Monday 00:00. From Friday
 * to Sunday it is the current one, on other days the next one.
 */
final class Weekend
{
    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} start and end, as UTC
     */
    public static function around(CarbonImmutable $now): array
    {
        $local = $now->setTimezone(EventTimes::zone())->startOfDay();
        $daysBack = match ($local->dayOfWeek) {
            CarbonImmutable::FRIDAY => 0,
            CarbonImmutable::SATURDAY => 1,
            CarbonImmutable::SUNDAY => 2,
            default => null,
        };
        $friday = $daysBack === null ? $local->next(CarbonImmutable::FRIDAY) : $local->subDays($daysBack);
        $start = CarbonImmutable::parse($friday->format('Y-m-d'), EventTimes::zone());
        $end = CarbonImmutable::parse($friday->addDays(3)->format('Y-m-d'), EventTimes::zone());

        return [$start->utc(), $end->utc()];
    }

    /**
     * "Friday, December 25 – Sunday, December 27".
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     */
    public static function label(array $window): string
    {
        [$friday, $sunday] = self::days($window);

        return $friday->format('l, F j').' – '.$sunday->format('l, F j');
    }

    /**
     * "Dec 25–27", or "Apr 30–May 2" across a month.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     */
    public static function shortLabel(array $window): string
    {
        [$friday, $sunday] = self::days($window);

        return $friday->format('M j').'–'.($friday->isSameMonth($sunday) ? $sunday->format('j') : $sunday->format('M j'));
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} Friday and Sunday, local
     */
    private static function days(array $window): array
    {
        $friday = $window[0]->setTimezone(EventTimes::zone());

        return [$friday, $window[1]->setTimezone(EventTimes::zone())->subDay()];
    }
}
