<?php

declare(strict_types=1);

namespace App\Actions\Beach;

use App\Data\Conditions\ForecastPeriod;
use App\Data\Conditions\SurfZoneDay;
use App\Data\Conditions\SurfZoneForecast;
use App\Data\Conditions\UvForecast;
use App\Data\Conditions\WaterTemperature;
use App\Data\Conditions\WeatherAlert;
use App\Data\Conditions\WeatherAlerts;
use App\Data\Conditions\WeatherReading;
use App\Enums\ConditionsKind;
use App\Enums\RipCurrentRisk;
use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Repositories\ConditionsReadingRepository;
use App\Services\Sources\Nws\NwsWeatherImporter;
use Carbon\CarbonImmutable;

/**
 * The browser suite's conditions for one beach, fresh at seed time: links
 * the beach to NWS where it has no link yet (the values NWS gives Navarre
 * Beach, without asking it), then writes its readings: today's rip current
 * risk High, a Rip Current Statement, 68° and Partly Sunny, water 60°, UV 3.
 * Only `lec:browser:seed` runs it.
 */
final readonly class SeedBrowserConditionsAction
{
    public const array NWS = ['nws_office' => 'MOB', 'nws_grid_x' => 97, 'nws_grid_y' => 56, 'nws_zone' => 'FLZ204', 'nws_station' => 'KPNS'];

    public function __construct(
        private BeachRepository $beaches,
        private LinkBeachStationsAction $linkStations,
        private ConditionsReadingRepository $readings,
    ) {}

    public function execute(Beach $beach): Beach
    {
        if ($beach->nws_zone === null || NwsWeatherImporter::gridpointKey($beach) === null) {
            $beach = $this->beaches->update($beach, [...self::NWS, 'nws_linked_at' => now()]);
        }

        $beach = $this->linkStations->execute($beach);
        $now = CarbonImmutable::now((string) config('lec.display_timezone'));
        $today = $now->startOfDay();
        $zone = (string) $beach->nws_zone;

        $this->readings->put(ConditionsKind::Weather, (string) NwsWeatherImporter::gridpointKey($beach), (new WeatherReading(
            temperatureF: 68,
            description: 'Partly Sunny',
            windMph: 8,
            windDirection: 'SE',
            observedAt: $now,
            today: new ForecastPeriod('Today', 72, 'Partly Sunny', true, $today->addHours(6), $today->addHours(18)),
            station: (string) $beach->nws_station,
        ))->toArray());

        $this->readings->put(ConditionsKind::Alerts, $zone, (new WeatherAlerts([
            new WeatherAlert('e2e-rip-current', 'Rip Current Statement', 'Rip Current Statement in effect through this evening', 'Moderate', $now->subHour(), $now->addHours(12)),
        ]))->toArray());

        $this->readings->put(ConditionsKind::SurfZone, $zone, (new SurfZoneForecast($zone, $today, [
            new SurfZoneDay('Today', RipCurrentRisk::High, 'Around 3 feet.', '3', 'around 60'),
            new SurfZoneDay('Tomorrow', RipCurrentRisk::Moderate, 'Around 2 feet.', '4', 'around 60'),
        ]))->toArray());

        if ($beach->water_temp_station !== null) {
            $this->readings->put(ConditionsKind::WaterTemp, $beach->water_temp_station, (new WaterTemperature(
                $beach->water_temp_station,
                (string) config("lec.stations.water_temp.{$beach->water_temp_station}.name", $beach->water_temp_station),
                60.0,
                $now,
            ))->toArray());
        }

        if ($beach->uv_zip !== null) {
            $this->readings->put(ConditionsKind::Uv, $beach->uv_zip, (new UvForecast($beach->uv_zip, 3, $today))->toArray());
        }

        return $beach;
    }
}
