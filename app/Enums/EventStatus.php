<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Whether an event still happens as announced. Only scheduled events are
 * listed; a canceled or postponed one keeps a page that says so.
 */
enum EventStatus: string
{
    case Scheduled = 'scheduled';
    case Postponed = 'postponed';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Postponed => 'Postponed',
            self::Canceled => 'Canceled',
        };
    }
}
