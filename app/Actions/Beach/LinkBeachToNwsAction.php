<?php

declare(strict_types=1);

namespace App\Actions\Beach;

use App\Exceptions\SourceException;
use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Services\Sources\Nws\NwsClient;

/**
 * Finds a beach's NWS forecast grid, forecast zone and nearest observation
 * station. NWS asks clients to check grid assignments again now and then;
 * `nws_linked_at` says when this was last done. A center NWS places in a
 * marine zone (on the waterline) keeps its grid but gets no zone: marine
 * zones carry no beach alerts or surf forecasts.
 */
final readonly class LinkBeachToNwsAction
{
    /**
     * Florida's public (land) forecast zones; marine zones start GMZ.
     */
    public const string LAND_ZONE_PREFIX = 'FLZ';

    public function __construct(
        private NwsClient $nws,
        private BeachRepository $beaches,
    ) {}

    /**
     * @throws SourceException
     */
    public function execute(Beach $beach): Beach
    {
        $point = $this->nws->point((float) $beach->latitude, (float) $beach->longitude);

        return $this->beaches->update($beach, [
            'nws_office' => $point->office,
            'nws_grid_x' => $point->gridX,
            'nws_grid_y' => $point->gridY,
            'nws_zone' => str_starts_with($point->zone, self::LAND_ZONE_PREFIX) ? $point->zone : null,
            'nws_station' => $this->nws->nearestStation($point),
            'nws_linked_at' => now(),
        ]);
    }
}
