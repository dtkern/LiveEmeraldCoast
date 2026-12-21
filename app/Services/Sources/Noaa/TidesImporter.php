<?php

declare(strict_types=1);

namespace App\Services\Sources\Noaa;

use App\Contracts\Importer;
use App\Data\Conditions\TideEvent;
use App\Data\Conditions\TidePredictions;
use App\Data\ImportResult;
use App\Enums\ConditionsKind;
use App\Enums\ImportSource;
use App\Repositories\BeachRepository;
use App\Repositories\ConditionsReadingRepository;
use App\Services\Sources\PerStation;
use Carbon\CarbonImmutable;

/**
 * Three days of high and low tides for every tide station a visible beach
 * reads from.
 */
final readonly class TidesImporter implements Importer
{
    public function __construct(
        private CoopsClient $coops,
        private BeachRepository $beaches,
        private ConditionsReadingRepository $readings,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::NoaaTides;
    }

    public function import(): ImportResult
    {
        return PerStation::run(ImportSource::NoaaTides, $this->beaches->visibleDistinct('tide_station'), function (string $station): void {
            $events = array_map(fn (array $row): TideEvent => new TideEvent(
                at: CarbonImmutable::parse($row['t'], 'UTC'),
                heightFt: (float) $row['v'],
                isHigh: $row['type'] === 'H',
            ), $this->coops->hiLoPredictions($station, CarbonImmutable::now()));

            $name = (string) config("lec.stations.tide.{$station}.name", $station);
            $this->readings->put(ConditionsKind::Tides, $station, (new TidePredictions($station, $name, $events))->toArray());
        }, 'No tides from');
    }
}
