<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\RedTideSample;
use Carbon\CarbonInterface;

final class RedTideSampleRepository
{
    public function findByHabId(string $habId): ?RedTideSample
    {
        return RedTideSample::query()->where('hab_id', $habId)->first();
    }

    /**
     * The worst sample within the distance taken on or after the date; of
     * equally bad samples, the latest.
     */
    public function worstNear(float $latitude, float $longitude, float $miles, CarbonInterface $since): ?RedTideSample
    {
        return RedTideSample::query()
            ->where('sampled_on', '>=', $since->toDateString())
            ->whereRaw('ST_Distance_Sphere(POINT(longitude, latitude), POINT(?, ?)) <= ?', [$longitude, $latitude, $miles * 1609.344])
            ->get()
            ->sort(fn (RedTideSample $a, RedTideSample $b): int => [$b->level->rank(), $b->sampled_on, $b->id] <=> [$a->level->rank(), $a->sampled_on, $a->id])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): RedTideSample
    {
        return RedTideSample::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(RedTideSample $sample, array $attributes): RedTideSample
    {
        $sample->fill($attributes)->save();

        return $sample;
    }

    /**
     * @return int how many were deleted
     */
    public function deleteSampledBefore(CarbonInterface $date): int
    {
        return RedTideSample::query()->where('sampled_on', '<', $date->toDateString())->delete();
    }
}
