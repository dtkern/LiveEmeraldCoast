<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ActivitySource;
use App\Models\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads and writes of activities.
 */
final class ActivityRepository
{
    /**
     * The one rule of a listed activity, used by every list, section,
     * sitemap and count: visible, still in its partner's answer, in a
     * visible town, from a partner that is switched on.
     *
     * @return Builder<Activity>
     */
    public function listed(): Builder
    {
        $connected = array_filter(
            ActivitySource::cases(),
            fn (ActivitySource $source): bool => $source->importSource()->isEnabled(),
        );

        return Activity::query()
            ->whereIn('source', $connected)
            ->where('is_visible', true)
            ->whereNull('missing_since')
            ->whereHas('town', fn (Builder $town) => $town->where('is_visible', true));
    }

    public function findListedBySlug(string $slug): ?Activity
    {
        return $this->listed()->where('slug', $slug)->first();
    }

    /**
     * Listed activities in these towns.
     *
     * @param  list<int>  $townIds
     * @return Builder<Activity>
     */
    public function inTowns(array $townIds): Builder
    {
        return $this->listed()->whereIn('town_id', $townIds);
    }

    /**
     * Listed activities within the distance, nearest first, then best rated.
     *
     * @return Collection<int, Activity>
     */
    public function nearby(float $latitude, float $longitude, float $miles, int $limit): Collection
    {
        $distance = 'ST_Distance_Sphere(POINT(longitude, latitude), POINT(?, ?))';

        return $this->listed()
            ->whereRaw("{$distance} <= ?", [$longitude, $latitude, $miles * PlaceRepository::METERS_PER_MILE])
            ->orderByRaw($distance, [$longitude, $latitude])
            ->orderByDesc('rating')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function slugIsTaken(string $slug): bool
    {
        return Activity::query()->where('slug', $slug)->exists();
    }

    /**
     * Every activity of the source, missing ones included, keyed by its id there.
     *
     * @return Collection<string, Activity>
     */
    public function allOfSource(ActivitySource $source): Collection
    {
        /** @var Collection<string, Activity> */
        return Activity::query()->where('source', $source)->get()->keyBy(fn (Activity $activity): string => $activity->external_id);
    }

    public function onFileCount(ActivitySource $source): int
    {
        return Activity::query()->where('source', $source)->whereNull('missing_since')->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Activity
    {
        return Activity::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Activity $activity, array $attributes): Activity
    {
        $activity->fill($attributes)->save();

        return $activity;
    }
}
