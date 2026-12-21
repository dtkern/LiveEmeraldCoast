<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Town;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads and writes of towns.
 */
final class TownRepository
{
    public function findVisibleBySlug(string $slug): ?Town
    {
        return Town::query()->where('slug', $slug)->where('is_visible', true)->first();
    }

    public function find(int $id): ?Town
    {
        return Town::query()->find($id);
    }

    public function findBySlug(string $slug): ?Town
    {
        return Town::query()->where('slug', $slug)->first();
    }

    public function firstVisible(): ?Town
    {
        return Town::query()->where('is_visible', true)->orderBy('name')->first();
    }

    /**
     * The visible town whose center is closest to the point.
     */
    public function nearest(float $latitude, float $longitude): ?Town
    {
        return Town::query()
            ->where('is_visible', true)
            ->orderByRaw('ST_Distance_Sphere(POINT(longitude, latitude), POINT(?, ?))', [$longitude, $latitude])
            ->first();
    }

    /**
     * @return Collection<int, Town>
     */
    public function allVisible(): Collection
    {
        return Town::query()->where('is_visible', true)->orderBy('name')->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Town
    {
        return Town::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Town $town, array $attributes): Town
    {
        $town->fill($attributes)->save();

        return $town;
    }

    /**
     * @param  list<int>  $areaIds
     */
    public function syncAreas(Town $town, array $areaIds): void
    {
        $town->areas()->sync($areaIds);
        $town->unsetRelation('areas');
    }
}
