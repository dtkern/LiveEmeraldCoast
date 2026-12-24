<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\AdSlot;
use App\Models\HouseAd;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads and writes of the owner's own ads, and the daily pick per slot.
 */
final class HouseAdRepository
{
    /**
     * The ad with this id while it can show on the day (a coast date):
     * active and inside its dates.
     */
    public function findShowable(int $id, CarbonImmutable $day): ?HouseAd
    {
        $date = $day->toDateString();

        return HouseAd::query()
            ->with('media')
            ->whereKey($id)
            ->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->whereNull('starts_on')->orWhere('starts_on', '<=', $date))
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
            ->first();
    }

    /**
     * The ad a slot shows on a coast day: of the ads running that day in
     * the slot (active, between their dates, for every area or for one of
     * the given areas; no areas match only ads for every area), by id, the
     * one at the day of the year modulo their count. Given categories
     * (AdCategories keys) narrow it to ads for every category page or for
     * one of them; none: no category filter.
     *
     * @param  list<int>  $areaIds
     * @param  list<string>  $categories
     */
    public function pick(AdSlot $slot, array $areaIds, CarbonImmutable $day, array $categories = []): ?HouseAd
    {
        $date = $day->toDateString();

        $ads = HouseAd::query()
            ->with('media')
            ->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->whereNull('starts_on')->orWhere('starts_on', '<=', $date))
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
            ->whereJsonContains('slots', $slot->value)
            ->where(function (Builder $query) use ($areaIds): void {
                $query->whereNull('area_ids')->orWhereJsonLength('area_ids', 0);

                foreach ($areaIds as $areaId) {
                    $query->orWhereJsonContains('area_ids', $areaId);
                }
            })
            ->when($categories !== [], fn (Builder $query): Builder => $query->where(function (Builder $query) use ($categories): void {
                $query->whereNull('categories')->orWhereJsonLength('categories', 0);

                foreach ($categories as $category) {
                    $query->orWhereJsonContains('categories', $category);
                }
            }))
            ->orderBy('id')
            ->get();

        if ($ads->isEmpty()) {
            return null;
        }

        return $ads->values()->get($day->dayOfYear % $ads->count());
    }

    public function findByHeadline(string $headline): ?HouseAd
    {
        return HouseAd::query()->where('headline', $headline)->first();
    }

    /**
     * The active ads whose headline is none of the given ones.
     *
     * @param  list<string>  $headlines
     * @return Collection<int, HouseAd>
     */
    public function activeExcept(array $headlines): Collection
    {
        return HouseAd::query()->where('is_active', true)->whereNotIn('headline', $headlines)->orderBy('id')->get();
    }

    /**
     * @return Builder<HouseAd>
     */
    public function query(): Builder
    {
        return HouseAd::query();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): HouseAd
    {
        return HouseAd::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(HouseAd $ad, array $attributes): HouseAd
    {
        $ad->update($attributes);

        return $ad;
    }

    public function delete(HouseAd $ad): void
    {
        $ad->delete();
    }
}
