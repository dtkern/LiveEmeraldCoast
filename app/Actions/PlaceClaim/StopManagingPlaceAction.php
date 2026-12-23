<?php

declare(strict_types=1);

namespace App\Actions\PlaceClaim;

use App\Models\Place;
use App\Notifications\PlaceManagementEnded;
use App\Repositories\PlaceRepository;

/**
 * The owner takes a place back from the member who manages it: they can no
 * longer change it, what they changed stays on the page (and locked from
 * the import until the owner unlocks it), and they are told by mail.
 */
final readonly class StopManagingPlaceAction
{
    public function __construct(
        private PlaceRepository $places,
    ) {}

    public function execute(Place $place): Place
    {
        $manager = $place->claimedBy;

        if ($manager === null) {
            return $place;
        }

        $place = $this->places->update($place, ['claimed_by_id' => null]);
        $manager->notify(new PlaceManagementEnded($place->name));

        return $place;
    }
}
