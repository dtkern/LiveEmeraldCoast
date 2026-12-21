<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use Illuminate\Database\Eloquent\Collection;

final class BeachAccessPointRepository
{
    public function bySourceAndExternalId(AccessPointSource $source, string $externalId): ?BeachAccessPoint
    {
        return BeachAccessPoint::query()->where('source', $source)->where('external_id', $externalId)->first();
    }

    /**
     * The points of a source that are still in it (not marked missing).
     *
     * @return Collection<int, BeachAccessPoint>
     */
    public function activeOfSource(AccessPointSource $source): Collection
    {
        return BeachAccessPoint::query()->where('source', $source)->whereNull('missing_since')->get();
    }

    /**
     * Every point of a source, missing ones included, by external id.
     *
     * @return Collection<int, BeachAccessPoint>
     */
    public function allOfSource(AccessPointSource $source): Collection
    {
        return BeachAccessPoint::query()->where('source', $source)->get();
    }

    /**
     * The points of a source in a county that are still in it.
     *
     * @return Collection<int, BeachAccessPoint>
     */
    public function activeOfSourceInCounty(AccessPointSource $source, County $county): Collection
    {
        return BeachAccessPoint::query()->where('source', $source)->where('county', $county)->whereNull('missing_since')->get();
    }

    /**
     * Every point whose beach the owner did not pick.
     *
     * @return Collection<int, BeachAccessPoint>
     */
    public function unlockedForAssignment(): Collection
    {
        return BeachAccessPoint::query()
            ->where(fn ($query) => $query->whereNull('locked_fields')->orWhereJsonDoesntContain('locked_fields', 'beach_id'))
            ->get();
    }

    /**
     * @return Collection<int, BeachAccessPoint>
     */
    public function ofBeach(Beach $beach): Collection
    {
        return BeachAccessPoint::query()->where('beach_id', $beach->id)->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): BeachAccessPoint
    {
        return BeachAccessPoint::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(BeachAccessPoint $point, array $attributes): BeachAccessPoint
    {
        $point->fill($attributes)->save();

        return $point;
    }
}
