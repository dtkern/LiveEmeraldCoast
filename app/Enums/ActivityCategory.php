<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The "Things to do" groups an activity falls in (ActivityCategorizer).
 */
enum ActivityCategory: string
{
    case Fishing = 'fishing';
    case Dolphins = 'dolphins';
    case Snorkeling = 'snorkeling';
    case Paddling = 'paddling';
    case WaterSports = 'water_sports';
    case Cruises = 'cruises';
    case FoodDrink = 'food_drink';
    case Outdoors = 'outdoors';
    case Tours = 'tours';

    public function label(): string
    {
        return match ($this) {
            self::Fishing => 'Fishing trips',
            self::Dolphins => 'Dolphin cruises',
            self::Snorkeling => 'Snorkeling and diving',
            self::Paddling => 'Kayaks and paddleboards',
            self::WaterSports => 'Water sports',
            self::Cruises => 'Boat tours and cruises',
            self::FoodDrink => 'Food and drink',
            self::Outdoors => 'Outdoors',
            self::Tours => 'Tours',
        };
    }
}
