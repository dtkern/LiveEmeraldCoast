<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Geohash encoding (Ticketmaster's `geoPoint` takes one).
 */
final class Geohash
{
    private const string ALPHABET = '0123456789bcdefghjkmnpqrstuvwxyz';

    public static function encode(float $latitude, float $longitude, int $precision = 9): string
    {
        $latRange = [-90.0, 90.0];
        $lngRange = [-180.0, 180.0];
        $hash = '';
        $bits = 0;
        $value = 0;
        $even = true;

        while (strlen($hash) < $precision) {
            if ($even) {
                $mid = ($lngRange[0] + $lngRange[1]) / 2;
                $value <<= 1;

                if ($longitude >= $mid) {
                    $value |= 1;
                    $lngRange[0] = $mid;
                } else {
                    $lngRange[1] = $mid;
                }
            } else {
                $mid = ($latRange[0] + $latRange[1]) / 2;
                $value <<= 1;

                if ($latitude >= $mid) {
                    $value |= 1;
                    $latRange[0] = $mid;
                } else {
                    $latRange[1] = $mid;
                }
            }

            $even = ! $even;

            if (++$bits === 5) {
                $hash .= self::ALPHABET[$value];
                $bits = 0;
                $value = 0;
            }
        }

        return $hash;
    }
}
