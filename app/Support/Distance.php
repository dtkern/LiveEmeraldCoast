<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Great-circle distance (haversine) in miles.
 */
final class Distance
{
    public const float EARTH_RADIUS_MILES = 3958.8;

    public static function miles(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_MILES * asin(min(1.0, sqrt($a)));
    }

    /**
     * "0.8 mi" under ten miles, "12 mi" from there.
     */
    public static function label(float $miles): string
    {
        return ($miles < 10 ? number_format($miles, 1) : (string) (int) round($miles)).' mi';
    }
}
