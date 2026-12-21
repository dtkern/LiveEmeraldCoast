<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\WaterQualitySite;
use App\Support\Distance;
use Illuminate\Database\Eloquent\Collection;

final class WaterQualitySiteRepository
{
    /**
     * @return Collection<int, WaterQualitySite>
     */
    public function all(): Collection
    {
        return WaterQualitySite::query()->orderBy('name')->get();
    }

    /**
     * The nearest active site still in the source, within the distance.
     */
    public function nearestActive(float $latitude, float $longitude, float $miles): ?WaterQualitySite
    {
        return WaterQualitySite::query()
            ->where('is_active', true)
            ->whereNull('missing_since')
            ->get()
            ->map(fn (WaterQualitySite $site): array => [$site, Distance::miles($latitude, $longitude, (float) $site->latitude, (float) $site->longitude)])
            ->filter(fn (array $pair): bool => $pair[1] <= $miles)
            ->sortBy(fn (array $pair): float => $pair[1])
            ->first()[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): WaterQualitySite
    {
        return WaterQualitySite::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(WaterQualitySite $site, array $attributes): WaterQualitySite
    {
        $site->fill($attributes)->save();

        return $site;
    }
}
