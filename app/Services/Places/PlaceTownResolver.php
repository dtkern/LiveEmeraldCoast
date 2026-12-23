<?php

declare(strict_types=1);

namespace App\Services\Places;

use App\Data\PlaceData;
use App\Models\Town;
use App\Repositories\TownRepository;
use App\Support\Distance;
use Illuminate\Database\Eloquent\Collection;

/**
 * The coast town a place belongs to (spec 6.1), among the visible towns
 * within `lec.places.town_radius_miles`: the nearest when its center is
 * within `town_snap_miles` (postal cities are coarse: 30A businesses give
 * "Santa Rosa Beach"), else the one named by the place's city, else the
 * nearest. A place farther
 * from every town is not on the coast (the Overpass box reaches inland).
 */
final class PlaceTownResolver
{
    /** @var Collection<int, Town>|null */
    private ?Collection $towns = null;

    public function __construct(private readonly TownRepository $repository) {}

    public function resolve(PlaceData $place): ?Town
    {
        $radius = (float) config('lec.places.town_radius_miles');
        $city = $place->city === null ? null : mb_strtolower($place->city);
        $named = null;
        $nearest = null;
        $nearestMiles = INF;

        foreach ($this->towns() as $town) {
            $miles = Distance::miles($place->latitude, $place->longitude, (float) $town->latitude, (float) $town->longitude);

            if ($miles > $radius) {
                continue;
            }

            if ($city !== null && mb_strtolower($town->name) === $city) {
                $named = $town;
            }

            if ($miles < $nearestMiles) {
                $nearest = $town;
                $nearestMiles = $miles;
            }
        }

        if ($nearest !== null && $nearestMiles <= (float) config('lec.places.town_snap_miles')) {
            return $nearest;
        }

        return $named ?? $nearest;
    }

    /**
     * @return Collection<int, Town>
     */
    private function towns(): Collection
    {
        return $this->towns ??= $this->repository->allVisible();
    }
}
