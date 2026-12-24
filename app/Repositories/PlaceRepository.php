<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PlaceCategory;
use App\Enums\PlaceKind;
use App\Models\Place;
use App\Models\Town;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    /**
     * How many listed places, of any category, the towns have.
     *
     * @param  list<int>  $townIds
     */
    public function listedCountInTowns(array $townIds): int
    {
        return $this->listed()->whereIn('town_id', $townIds)->count();
    }

    public function findListedBySlug(string $slug): ?Place
    {
        return $this->listed()->where('slug', $slug)->first();
    }

    /**
     * Listed places of the category within the distance, nearest first,
     * with their town and `distance_meters`.
     *
     * @return Collection<int, Place>
     */
    public function nearby(float $latitude, float $longitude, PlaceCategory $category, float $miles, int $limit): Collection
    {
        $distance = 'ST_Distance_Sphere(POINT(longitude, latitude), POINT(?, ?))';

        return $this->listed()
            ->where('category', $category)
            ->select('places.*')
            ->selectRaw("{$distance} AS distance_meters", [$longitude, $latitude])
            ->with('town')
            ->whereRaw("{$distance} <= ?", [$longitude, $latitude, $miles * self::METERS_PER_MILE])
            ->orderBy('distance_meters')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Listed places of the category, in these towns (null: every town) and
     * of this kind (null: every kind), with their town: nearest the given
     * town first, carrying `distance_meters`, else by name.
     *
     * @param  list<int>|null  $townIds
     * @return LengthAwarePaginator<int, Place>
     */
    public function paginateListed(PlaceCategory $category, ?array $townIds, ?PlaceKind $kind, ?Town $from, int $perPage): LengthAwarePaginator
    {
        return $this->paginateListedOfKinds($category, $townIds, $kind === null ? [] : [$kind], $from, $perPage);
    }

    /**
     * As paginateListed, of any of these kinds (empty: every kind).
     *
     * @param  list<int>|null  $townIds
     * @param  list<PlaceKind>  $kinds
     * @return LengthAwarePaginator<int, Place>
     */
    public function paginateListedOfKinds(PlaceCategory $category, ?array $townIds, array $kinds, ?Town $from, int $perPage): LengthAwarePaginator
    {
        $query = $this->listedOf($category, $townIds)
            ->when($kinds !== [], fn (Builder $query) => $query->whereIn('kind', $kinds))
            ->with('town');

        if ($from !== null) {
            $query->select('places.*')
                ->selectRaw('ST_Distance_Sphere(POINT(longitude, latitude), POINT(?, ?)) AS distance_meters', [(float) $from->longitude, (float) $from->latitude])
                ->orderBy('distance_meters');
        }

        return $query->orderBy('name')->orderBy('id')->paginate($perPage);
    }

    /**
     * How many listed places of each kind the category has in these towns,
     * in the kinds' order, leaving out kinds with none.
     *
     * @param  list<int>|null  $townIds
     * @return array<string, int> kind value => count
     */
    public function listedKindCounts(PlaceCategory $category, ?array $townIds): array
    {
        /** @var array<string, int> $counts */
        $counts = $this->listedOf($category, $townIds)
            ->selectRaw('kind, COUNT(*) AS aggregate')
            ->groupBy('kind')
            ->pluck('aggregate', 'kind')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $ordered = [];

        foreach (PlaceKind::of($category) as $kind) {
            if (($counts[$kind->value] ?? 0) > 0) {
                $ordered[$kind->value] = $counts[$kind->value];
            }
        }

        return $ordered;
    }

    /**
     * Listed places of the category in these towns, by name, with their town.
     *
     * @param  list<int>  $townIds
     * @return Collection<int, Place>
     */
    public function listedInTowns(PlaceCategory $category, array $townIds, int $limit): Collection
    {
        return $this->listedOf($category, $townIds)->with('town')->orderBy('name')->orderBy('id')->limit($limit)->get();
    }

    /**
     * Listed places of a category in the towns for the newsletter's "Places
     * to try": those with their own main photo first, then the others,
     * each by id, leaving out some ids.
     *
     * @param  list<int>  $townIds
     * @param  list<int>  $exceptIds
     * @return list<int>
     */
    public function listedForNewsletter(PlaceCategory $category, array $townIds, array $exceptIds, int $limit): array
    {
        return array_values(array_map(intval(...), $this->listed()
            ->where('category', $category)
            ->whereIn('town_id', $townIds)
            ->when($exceptIds !== [], fn (Builder $query) => $query->whereNotIn('id', $exceptIds))
            ->orderByRaw('main_media_id IS NULL')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->all()));
    }

    /**
     * Listed places in the towns whose name contains the text, by name, as
     * id => "Name (Town)": the dashboard's place search.
     *
     * @param  list<int>  $townIds
     * @return array<int, string>
     */
    public function searchListedInTowns(array $townIds, string $search, int $limit): array
    {
        return $this->listed()
            ->with('town')
            ->whereIn('town_id', $townIds)
            ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn (Place $place): array => [$place->id => "{$place->name} ({$place->town->name})"])
            ->all();
    }

    /**
     * Whether the place is listed and in one of the towns.
     *
     * @param  list<int>  $townIds
     */
    public function isListedInTowns(int $id, array $townIds): bool
    {
        return $this->listed()->whereKey($id)->whereIn('town_id', $townIds)->exists();
    }

    /**
     * The listed place with this id, or null.
     */
    public function findListed(int $id): ?Place
    {
        return $this->listed()->whereKey($id)->first();
    }

    /**
     * The listed places among these ids, in the ids' order, with their town and photo.
     *
     * @param  list<int>  $ids
     * @return list<Place>
     */
    public function listedByIdsInOrder(array $ids): array
    {
        $places = $ids === [] ? new Collection : $this->listed()->whereKey($ids)->with(['town', 'mainPhoto'])->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id): ?Place => $places->get($id), $ids)));
    }

    /**
     * Every listed place with what the sitemap needs, by id.
     *
     * @return Collection<int, Place>
     */
    public function listedForSitemap(): Collection
    {
        return $this->listed()->orderBy('id')->get(['id', 'slug', 'town_id', 'updated_at', 'noindex', 'canonical_url']);
    }

    /**
     * @param  list<int>|null  $townIds
     * @return Builder<Place>
     */
    private function listedOf(PlaceCategory $category, ?array $townIds): Builder
    {
        return $this->listed()
            ->where('category', $category)
            ->when($townIds !== null, fn (Builder $query) => $query->whereIn('town_id', $townIds));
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

    /**
     * Places on file whose picture the owner has not locked, with a Wikidata id and no picture, never looked up or last
     * looked up before $checkedBefore, least recently looked up first.
     *
     * @return Collection<int, Place>
     */
    public function needingWikimediaPicture(CarbonInterface $checkedBefore, int $limit): Collection
    {
        return Place::query()
            ->whereNotNull('wikidata')
            ->whereNull('main_media_id')
            ->whereNull('missing_since')
            ->where(fn (Builder $query) => $query->whereNull('locked_fields')->orWhereJsonDoesntContain('locked_fields', 'main_media_id'))
            ->where(fn (Builder $query) => $query->whereNull('wikimedia_checked_at')->orWhere('wikimedia_checked_at', '<', $checkedBefore))
            ->orderBy('wikimedia_checked_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The places a member manages; null (nobody signed in) matches none.
     *
     * @return Builder<Place>
     */
    public function claimedByQuery(?int $memberId): Builder
    {
        return Place::query()->with('town')->where('claimed_by_id', $memberId ?? 0)->whereNotNull('claimed_by_id');
    }

    /** A place by its slug, listed or not. */
    public function findBySlug(string $slug): ?Place
    {
        return Place::query()->where('slug', $slug)->first();
    }
}
