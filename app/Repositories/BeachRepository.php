<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Beach;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class BeachRepository
{
    public function findVisibleBySlug(string $slug): ?Beach
    {
        return Beach::query()->where('slug', $slug)->where('is_visible', true)->first();
    }

    public function find(int $id): ?Beach
    {
        return Beach::query()->find($id);
    }

    public function findBySlug(string $slug): ?Beach
    {
        return Beach::query()->where('slug', $slug)->first();
    }

    /**
     * @return Collection<int, Beach>
     */
    public function all(): Collection
    {
        return Beach::query()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Beach>
     */
    public function visible(): Collection
    {
        return Beach::query()->where('is_visible', true)->with('town.areas')->orderBy('name')->get();
    }

    /**
     * The visible beaches of some towns, by name.
     *
     * @param  list<int>  $townIds
     * @return Collection<int, Beach>
     */
    public function visibleInTowns(array $townIds, int $limit): Collection
    {
        return Beach::query()->where('is_visible', true)->whereIn('town_id', $townIds)->with('town')->orderBy('name')->limit($limit)->get();
    }

    /**
     * The first visible beach of the towns, by name, that is linked to an
     * NWS gridpoint (has weather data).
     *
     * @param  list<int>  $townIds
     */
    public function firstWithWeatherInTowns(array $townIds): ?Beach
    {
        return Beach::query()->where('is_visible', true)->whereIn('town_id', $townIds)->whereNotNull('nws_office')->orderBy('name')->orderBy('id')->first();
    }

    /**
     * How many beaches visibleInTowns() lists for the towns.
     *
     * @param  list<int>  $townIds
     */
    public function visibleCountInTowns(array $townIds): int
    {
        return Beach::query()->where('is_visible', true)->whereIn('town_id', $townIds)->count();
    }

    /**
     * The visible beaches nearest a point, nearest first.
     *
     * @return Collection<int, Beach>
     */
    public function nearestVisible(float $latitude, float $longitude, int $limit = 1, ?Beach $except = null, ?float $withinMiles = null): Collection
    {
        $distance = 'ST_Distance_Sphere(POINT(longitude, latitude), POINT(?, ?))';

        return Beach::query()
            ->where('is_visible', true)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
            ->when($withinMiles !== null, fn ($query) => $query->whereRaw("{$distance} <= ?", [$longitude, $latitude, (float) $withinMiles * 1609.344]))
            ->orderByRaw($distance, [$longitude, $latitude])
            ->limit($limit)
            ->get();
    }

    /**
     * The distinct values of a column over the visible beaches, sorted
     * (the stations, zones or ZIPs to fetch).
     *
     * @return list<string>
     */
    public function visibleDistinct(string $column): array
    {
        /** @var list<string> */
        return Beach::query()->where('is_visible', true)->whereNotNull($column)->distinct()->orderBy($column)->pluck($column)
            ->map(fn (mixed $value): string => (string) $value)->values()->all();
    }

    /**
     * The beaches access points can join: shown and not merged away.
     *
     * @return Collection<int, Beach>
     */
    public function assignable(): Collection
    {
        return Beach::query()->where('is_visible', true)->whereNull('merged_into_id')->get();
    }

    /**
     * @return Collection<int, Beach>
     */
    public function mergedInto(Beach $beach): Collection
    {
        return Beach::query()->where('merged_into_id', $beach->id)->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Beach
    {
        return Beach::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Beach $beach, array $attributes): Beach
    {
        $beach->fill($attributes)->save();

        return $beach;
    }

    /**
     * Beaches with a Wikidata id and no picture, never looked up or last
     * looked up before $checkedBefore, least recently looked up first.
     *
     * @return Collection<int, Beach>
     */
    public function needingWikimediaPicture(CarbonInterface $checkedBefore, int $limit): Collection
    {
        return Beach::query()
            ->whereNotNull('wikidata')
            ->whereNull('main_media_id')
            ->where(fn (Builder $query) => $query->whereNull('wikimedia_checked_at')->orWhere('wikimedia_checked_at', '<', $checkedBefore))
            ->orderBy('wikimedia_checked_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }
}
