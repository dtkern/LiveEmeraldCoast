<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The guide's main section a place belongs to: Eat, Stay or Things to do.
 */
enum PlaceCategory: string
{
    case Eat = 'eat';
    case Stay = 'stay';
    case Do = 'do';

    public function label(): string
    {
        return match ($this) {
            self::Eat => 'Eat',
            self::Stay => 'Stay',
            self::Do => 'Things to do',
        };
    }
}
