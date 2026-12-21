<?php

declare(strict_types=1);

namespace App\Actions\Beach;

use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Repositories\WaterQualitySiteRepository;

/**
 * Gives a beach the nearest active FDOH sampling site within 2 miles when
 * it has none, or when its site was retired or left the source. A site the
 * owner picked stays while it is active.
 */
final readonly class LinkBeachWaterQualitySiteAction
{
    public const float WITHIN_MILES = 2.0;

    public function __construct(
        private BeachRepository $beaches,
        private WaterQualitySiteRepository $sites,
    ) {}

    public function execute(Beach $beach): Beach
    {
        $current = $beach->waterQualitySite;

        if ($current !== null && $current->is_active && $current->missing_since === null) {
            return $beach;
        }

        $nearest = $this->sites->nearestActive((float) $beach->latitude, (float) $beach->longitude, self::WITHIN_MILES);

        return $nearest?->id === $beach->water_quality_site_id
            ? $beach
            : $this->beaches->update($beach, ['water_quality_site_id' => $nearest?->id]);
    }
}
