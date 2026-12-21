<?php

declare(strict_types=1);

namespace App\Services\Beaches;

use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Support\Distance;
use Illuminate\Support\Collection;

/**
 * Which beach an access point belongs to: the nearest of the beaches whose
 * radius contains it and whose keywords, if it has any, appear in the
 * point's name or area name (case ignored). Keywords keep street ends next
 * to a state park out of the park.
 */
final class BeachAssigner
{
    /**
     * @param  Collection<int, Beach>  $beaches
     */
    public function beachFor(BeachAccessPoint $point, Collection $beaches): ?Beach
    {
        $latitude = (float) $point->latitude;
        $longitude = (float) $point->longitude;
        $text = mb_strtolower($point->name.' '.$point->area_name);

        $best = null;
        $bestMiles = INF;

        foreach ($beaches as $beach) {
            $miles = Distance::miles($latitude, $longitude, (float) $beach->latitude, (float) $beach->longitude);

            if ($miles > $beach->assign_radius_miles || $miles >= $bestMiles || ! self::matchesKeywords($beach, $text)) {
                continue;
            }

            $best = $beach;
            $bestMiles = $miles;
        }

        return $best;
    }

    private static function matchesKeywords(Beach $beach, string $text): bool
    {
        $keywords = array_filter($beach->assign_keywords ?? [], fn (string $keyword): bool => trim($keyword) !== '');

        if ($keywords === []) {
            return true;
        }

        foreach ($keywords as $keyword) {
            if (str_contains($text, mb_strtolower(trim($keyword)))) {
                return true;
            }
        }

        return false;
    }
}
