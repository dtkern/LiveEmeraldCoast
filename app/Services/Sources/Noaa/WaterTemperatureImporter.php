<?php

declare(strict_types=1);

namespace App\Services\Sources\Noaa;

use App\Contracts\Importer;
use App\Data\Conditions\WaterTemperature;
use App\Data\ImportResult;
use App\Enums\ConditionsKind;
use App\Enums\ImportSource;
use App\Repositories\BeachRepository;
use App\Repositories\ConditionsReadingRepository;
use App\Services\Sources\PerStation;
use Carbon\CarbonImmutable;

/**
 * The latest water temperature of every station a visible beach reads from.
 */
final readonly class WaterTemperatureImporter implements Importer
{
    public function __construct(
        private CoopsClient $coops,
        private BeachRepository $beaches,
        private ConditionsReadingRepository $readings,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::NoaaWaterTemp;
    }

    public function import(): ImportResult
    {
        return PerStation::run(ImportSource::NoaaWaterTemp, $this->beaches->visibleDistinct('water_temp_station'), function (string $station): void {
            $latest = $this->coops->latestWaterTemperature($station);
            $name = (string) config("lec.stations.water_temp.{$station}.name", $station);

            $this->readings->put(ConditionsKind::WaterTemp, $station, (new WaterTemperature(
                station: $station,
                stationName: $name,
                fahrenheit: (float) $latest['v'],
                observedAt: CarbonImmutable::parse($latest['t'], 'UTC'),
            ))->toArray());
        }, 'No water temperature from');
    }
}
