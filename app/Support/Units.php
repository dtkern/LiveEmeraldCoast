<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The conversions from the metric units NWS reports in to the ones the
 * site shows.
 */
final class Units
{
    private const array COMPASS = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];

    public static function fahrenheit(?float $celsius): ?int
    {
        return $celsius === null ? null : (int) round($celsius * 9 / 5 + 32);
    }

    public static function mph(?float $kmh): ?int
    {
        return $kmh === null ? null : (int) round($kmh * 0.621371);
    }

    /**
     * The nearest of the 16 compass points.
     */
    public static function compass(?float $degrees): ?string
    {
        if ($degrees === null) {
            return null;
        }

        $index = (int) round(fmod(fmod($degrees, 360) + 360, 360) / 22.5) % 16;

        return self::COMPASS[$index];
    }
}
