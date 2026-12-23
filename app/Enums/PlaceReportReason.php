<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a visitor reports a place.
 */
enum PlaceReportReason: string
{
    case Closed = 'closed';
    case WrongHours = 'wrong_hours';
    case WrongLocation = 'wrong_location';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Closed => "It's closed for good",
            self::WrongHours => 'The hours are wrong',
            self::WrongLocation => "It's in the wrong place on the map",
            self::Other => 'Something else',
        };
    }
}
