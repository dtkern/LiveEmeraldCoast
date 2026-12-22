<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Event;

/**
 * The fields of an imported event that an import leaves alone.
 */
final class EventLocks
{
    /**
     * The locked fields, with the whole time group (Event::TIME_FIELDS) when
     * any of its fields is locked.
     *
     * @param  array<int, string>|null  $locks
     * @return list<string>
     */
    public static function withTimeGroup(?array $locks): array
    {
        $locks = array_values($locks ?? []);

        return array_intersect(Event::TIME_FIELDS, $locks) === []
            ? $locks
            : array_values(array_unique([...$locks, ...Event::TIME_FIELDS]));
    }
}
