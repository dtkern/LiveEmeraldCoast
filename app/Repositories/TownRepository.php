<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Area;
use App\Models\Town;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * The visible towns that share an area with the town, the town itself
     * included (when visible).
     *
     * @return list<int>
     */
    public function visibleIdsNear(Town $town): array
    {
        $areaIds = $town->areas()->pluck('areas.id')->all();

        /** @var list<int> */
        return Town::query()
            ->where('is_visible', true)
            ->where(fn ($query) => $query
                ->whereKey($town->id)
                ->orWhereHas('areas', fn ($areas) => $areas->whereIn('areas.id', $areaIds)))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * The visible towns of the area.
     *
     * @return list<int>
     */
    public function visibleIdsInArea(Area $area): array
    {
        /** @var list<int> */
        return $area->towns()->where('is_visible', true)->pluck('towns.id')->map(fn (mixed $id): int => (int) $id)->all();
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

    /**
     * Towns with a Wikidata id and no picture, never looked up or last
     * looked up before $checkedBefore, least recently looked up first.
     *
     * @return Collection<int, Town>
     */
    public function needingWikimediaPicture(CarbonInterface $checkedBefore, int $limit): Collection
    {
        return Town::query()
            ->whereNotNull('wikidata')
            ->whereNull('main_media_id')
            ->where(fn (Builder $query) => $query->whereNull('wikimedia_checked_at')->orWhere('wikimedia_checked_at', '<', $checkedBefore))
            ->orderBy('wikimedia_checked_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }
}
