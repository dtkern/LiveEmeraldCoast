<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ReviewStatus;
use App\Models\Place;
use App\Models\PlaceClaim;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads and writes of members' claims on places.
 */
final class PlaceClaimRepository
{
    /**
     * @return Builder<PlaceClaim>
     */
    public function query(): Builder
    {
        return PlaceClaim::query();
    }

    public function hasPending(User $member, Place $place): bool
    {
        return PlaceClaim::query()
            ->where('user_id', $member->id)
            ->where('place_id', $place->id)
            ->where('status', ReviewStatus::Pending)
            ->exists();
    }

    /**
     * The place's other pending claims.
     *
     * @return Collection<int, PlaceClaim>
     */
    public function otherPending(PlaceClaim $claim): Collection
    {
        return PlaceClaim::query()
            ->where('place_id', $claim->place_id)
            ->whereKeyNot($claim->id)
            ->where('status', ReviewStatus::Pending)
            ->with(['place', 'user'])
            ->get();
    }

    /**
     * The member's claims that are not approved (an approved claim is a place in their list), newest first.
     *
     * @return Collection<int, PlaceClaim>
     */
    public function openOrDeclinedOf(User $member): Collection
    {
        return PlaceClaim::query()
            ->where('user_id', $member->id)
            ->whereIn('status', [ReviewStatus::Pending, ReviewStatus::Rejected])
            ->with('place')
            ->latest()
            ->get();
    }

    public function pendingCount(): int
    {
        return PlaceClaim::query()->where('status', ReviewStatus::Pending)->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PlaceClaim
    {
        return PlaceClaim::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(PlaceClaim $claim, array $attributes): PlaceClaim
    {
        $claim->fill($attributes)->save();

        return $claim;
    }

    public function deleteForPlace(Place $place): void
    {
        PlaceClaim::query()->where('place_id', $place->id)->delete();
    }
}
