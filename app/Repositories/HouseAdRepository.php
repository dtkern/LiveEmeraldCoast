<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\AdSlot;
use App\Models\HouseAd;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads and writes of the owner's own ads, and the daily pick per slot.
 */
final class HouseAdRepository
{
    /**
     * The ad a slot shows on a coast day: of the ads running that day in
     * the slot (active, between their dates, for every area or for one of
     * the given areas; no areas match only ads for every area), by id, the
     * one at the day of the year modulo their count.
     *
     * @param  list<int>  $areaIds
     */
    public function pick(AdSlot $slot, array $areaIds, CarbonImmutable $day): ?HouseAd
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
            ->orderBy('id')
            ->get();

        if ($ads->isEmpty()) {
            return null;
        }

        return $ads->values()->get($day->dayOfYear % $ads->count());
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
