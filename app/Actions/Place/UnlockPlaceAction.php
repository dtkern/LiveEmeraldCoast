<?php

declare(strict_types=1);

namespace App\Actions\Place;

use App\Models\Place;
use App\Repositories\PlaceRepository;

/**
 * Hands a place back to OpenStreetMap: the next import overwrites the
 * owner's changes again.
 */
final readonly class UnlockPlaceAction
{
    public function __construct(private PlaceRepository $places) {}

    public function execute(Place $place): Place
    {
        return $this->places->update($place, ['locked_fields' => null]);
    }
}
