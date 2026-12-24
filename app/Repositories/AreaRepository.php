<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Area;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Reads and writes of areas and their town memberships.
 */
final class AreaRepository
{
    /**
     * Every area by position, with its visible towns (by name).
     *
     * @return Collection<int, Area>
     */
    public function ordered(): Collection
    {
        return Area::query()
            ->with(['towns' => fn (BelongsToMany $query): BelongsToMany => $query->where('is_visible', true)->orderBy('name')])
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * The town's first area in the owner's order, with its visible towns.
     */
    public function firstOfTown(int $townId): ?Area
    {
        return $this->ordered()->first(fn (Area $area): bool => $area->towns->contains('id', $townId));
    }

    /**
     * The ids of the area's towns.
     *
     * @return list<int>
     */
    public function townIdsOf(Area $area): array
    {
        return array_values(array_map(intval(...), $area->towns()->pluck('towns.id')->all()));
    }

    /**
     * The ids among the given ones that belong to an area.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function existingIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values(array_map(intval(...), Area::query()->whereKey($ids)->orderBy('id')->pluck('id')->all()));
    }

    public function find(int $id): ?Area
    {
        return Area::query()->find($id);
    }

    /**
     * The areas of these ids, in the areas' order (unknown ids dropped).
     *
     * @param  list<int>  $ids
     * @return list<Area>
     */
    public function findMany(array $ids): array
    {
        return array_values(Area::query()->whereKey($ids)->orderBy('position')->orderBy('id')->get()->all());
    }

    public function findBySlug(string $slug): ?Area
    {
        return Area::query()->where('slug', $slug)->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Area
    {
        return Area::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Area $area, array $attributes): Area
    {
        $area->fill($attributes)->save();

        return $area;
    }

    /**
     * @param  list<int>  $townIds
     */
    public function syncTowns(Area $area, array $townIds): void
    {
        $area->towns()->sync($townIds);
        $area->unsetRelation('towns');
    }

    /**
     * @param  list<int>  $townIds
     */
    public function attachTowns(Area $area, array $townIds): void
    {
        $area->towns()->syncWithoutDetaching($townIds);
        $area->unsetRelation('towns');
    }
}
