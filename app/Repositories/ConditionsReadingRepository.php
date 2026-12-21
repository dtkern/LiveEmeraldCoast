<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ConditionsKind;
use App\Models\ConditionsReading;
use Illuminate\Database\Eloquent\Collection;

final class ConditionsReadingRepository
{
    /**
     * Replaces the station's reading of that kind.
     *
     * @param  array<string, mixed>  $payload
     */
    public function put(ConditionsKind $kind, string $station, array $payload): void
    {
        ConditionsReading::query()->updateOrCreate(
            ['kind' => $kind, 'station' => $station],
            ['payload' => $payload, 'fetched_at' => now()],
        );
    }

    public function find(ConditionsKind $kind, string $station): ?ConditionsReading
    {
        return ConditionsReading::query()->where('kind', $kind)->where('station', $station)->first();
    }

    /**
     * @param  list<string>  $stations
     * @return Collection<int, ConditionsReading>
     */
    public function findMany(ConditionsKind $kind, array $stations): Collection
    {
        return ConditionsReading::query()->where('kind', $kind)->whereIn('station', $stations)->get();
    }
}
