<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ActivityCategory;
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
     * visible town, from a partner that is switched on (on a local
     * machine any partner, so seeded activities show without a key).
     *
     * @return Builder<Activity>
     */
    public function listed(): Builder
    {
        $connected = array_filter(
            ActivitySource::cases(),
            fn (ActivitySource $source): bool => $source->importSource()->isEnabled() || app()->environment('local'),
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

    /**
     * The best-rated listed activities in these towns (null: every town),
     * of the category (null: every category), with their town.
     *
     * @param  list<int>|null  $townIds
     * @return Collection<int, Activity>
     */
    public function bestRated(?array $townIds, ?ActivityCategory $category, int $limit): Collection
    {
        return $this->listed()
            ->when($townIds !== null, fn (Builder $query) => $query->whereIn('town_id', $townIds))
            ->when($category !== null, fn (Builder $query) => $query->where('category', $category))
            ->with('town')
            ->orderByRaw('rating IS NULL')
            ->orderByDesc('rating')
            ->orderByDesc('review_count')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The id of the best-rated listed activity in the towns, leaving out some ids.
     *
     * @param  list<int>  $townIds
     * @param  list<int>  $exceptIds
     */
    public function bestRatedIdExcept(array $townIds, array $exceptIds): ?int
    {
        $id = $this->listed()
            ->whereIn('town_id', $townIds)
            ->when($exceptIds !== [], fn (Builder $query) => $query->whereNotIn('id', $exceptIds))
            ->orderByRaw('rating IS NULL')
            ->orderByDesc('rating')
            ->orderByDesc('review_count')
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * The listed activity with this id, with its town, or null.
     */
    public function findListed(int $id): ?Activity
    {
        return $this->listed()->whereKey($id)->with('town')->first();
    }

    /**
     * How many listed activities each category has in these towns, in the
     * categories' order, leaving out empty ones.
     *
     * @param  list<int>|null  $townIds
     * @return array<string, int> category value => count
     */
    public function categoryCounts(?array $townIds): array
    {
        /** @var array<string, int> $counts */
        $counts = $this->listed()
            ->when($townIds !== null, fn (Builder $query) => $query->whereIn('town_id', $townIds))
            ->selectRaw('category, COUNT(*) AS aggregate')
            ->groupBy('category')
            ->pluck('aggregate', 'category')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $ordered = [];

        foreach (ActivityCategory::cases() as $category) {
            if (($counts[$category->value] ?? 0) > 0) {
                $ordered[$category->value] = $counts[$category->value];
            }
        }

        return $ordered;
    }

    /**
     * Up to $limit other listed activities in the same town, best rated first.
     *
     * @return Collection<int, Activity>
     */
    public function moreInTown(Activity $activity, int $limit): Collection
    {
        return $this->inTowns([$activity->town_id])
            ->whereKeyNot($activity->id)
            ->with('town')
            ->orderByDesc('rating')
            ->orderByDesc('review_count')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Every listed activity with what the sitemap needs, by id.
     *
     * @return Collection<int, Activity>
     */
    public function listedForSitemap(): Collection
    {
        return $this->listed()->orderBy('id')->get(['id', 'slug', 'updated_at', 'noindex', 'canonical_url']);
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
