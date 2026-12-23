<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PlaceCategory;
use App\Models\Place;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads and writes of places.
 */
final class PlaceRepository
{
    public const float METERS_PER_MILE = 1609.344;

    /**
     * The one rule of a listed place, used by every list, section, sitemap
     * and count: visible, still in OpenStreetMap's answer, not hidden by
     * reports, in a visible town.
     *
     * @return Builder<Place>
     */
    public function listed(): Builder
    {
        return Place::query()
            ->where('is_visible', true)
            ->whereNull('missing_since')
            ->whereNull('hidden_by_reports_at')
            ->whereHas('town', fn (Builder $town) => $town->where('is_visible', true));
    }

    public function findListedBySlug(string $slug): ?Place
    {
        return $this->listed()->where('slug', $slug)->first();
    }

    /**
     * Listed places of the category within the distance, nearest first.
     *
     * @return Collection<int, Place>
     */
    public function nearby(float $latitude, float $longitude, PlaceCategory $category, float $miles, int $limit): Collection
    {
        $distance = 'ST_Distance_Sphere(POINT(longitude, latitude), POINT(?, ?))';

        return $this->listed()
            ->where('category', $category)
            ->whereRaw("{$distance} <= ?", [$longitude, $latitude, $miles * self::METERS_PER_MILE])
            ->orderByRaw($distance, [$longitude, $latitude])
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function slugIsTaken(string $slug): bool
    {
        return Place::query()->where('slug', $slug)->exists();
    }

    /**
     * Every OpenStreetMap place on file, missing ones included, keyed by
     * `{osm_type}/{osm_id}`.
     *
     * @return Collection<string, Place>
     */
    public function allFromOsm(): Collection
    {
        /** @var Collection<string, Place> */
        return Place::query()
            ->whereNotNull('osm_id')
            ->get()
            ->keyBy(fn (Place $place): string => "{$place->osm_type}/{$place->osm_id}");
    }

    /**
     * The OpenStreetMap places on file that the last good answer had.
     */
    public function onFileOsmCount(): int
    {
        return Place::query()->whereNotNull('osm_id')->whereNull('missing_since')->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Place
    {
        return Place::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Place $place, array $attributes): Place
    {
        $place->fill($attributes)->save();

        return $place;
    }
}
