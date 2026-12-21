<?php

declare(strict_types=1);

namespace App\Actions\BeachAccessPoint;

use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Events\SiteContentChanged;
use App\Repositories\BeachAccessPointRepository;
use App\Support\Distance;

/**
 * The state and Walton County both list Walton's accesses, under different
 * names. A DEP point within 200 m of a Walton point is the same access: it
 * is marked a duplicate of the nearest one (hidden from the site, badged in
 * the dashboard). The county's record wins because it carries the access
 * numbers on the signs.
 */
final readonly class MarkDuplicateAccessPointsAction
{
    public const float WITHIN_MILES = 0.125;

    public function __construct(private BeachAccessPointRepository $points) {}

    /**
     * @return int how many DEP points are duplicates
     */
    public function execute(): int
    {
        $walton = $this->points->activeOfSource(AccessPointSource::Walton);
        $marked = 0;
        $changed = false;

        foreach ($this->points->activeOfSourceInCounty(AccessPointSource::Fdep, County::Walton) as $point) {
            $nearestId = null;
            $nearestMiles = self::WITHIN_MILES;

            foreach ($walton as $candidate) {
                $miles = Distance::miles((float) $point->latitude, (float) $point->longitude, (float) $candidate->latitude, (float) $candidate->longitude);

                if ($miles <= $nearestMiles) {
                    $nearestId = $candidate->id;
                    $nearestMiles = $miles;
                }
            }

            if ($nearestId !== null) {
                $marked++;
            }

            if ($nearestId !== $point->duplicate_of_id) {
                $this->points->update($point, ['duplicate_of_id' => $nearestId]);
                $changed = true;
            }
        }

        if ($changed) {
            SiteContentChanged::dispatch();
        }

        return $marked;
    }
}
