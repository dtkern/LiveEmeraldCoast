<?php

declare(strict_types=1);

namespace App\Services\Conditions;

use App\Data\Conditions\BeachConditions;
use App\Data\Conditions\FlagInfo;
use App\Data\Conditions\RedTideSummary;
use App\Data\Conditions\SurfZoneForecast;
use App\Data\Conditions\TidePredictions;
use App\Data\Conditions\UvForecast;
use App\Data\Conditions\WaterTemperature;
use App\Data\Conditions\WeatherAlert;
use App\Data\Conditions\WeatherAlerts;
use App\Data\Conditions\WeatherReading;
use App\Enums\ConditionsKind;
use App\Enums\RipCurrentRisk;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Repositories\ConditionsReadingRepository;
use App\Repositories\RedTideSampleRepository;
use App\Services\Sources\Nws\NwsWeatherImporter;
use Carbon\CarbonImmutable;

/**
 * A beach's conditions from the stored readings, each left out once it is
 * too old to trust. "Now" and "today" are the coast's (America/Chicago).
 */
final class BeachConditionsService
{
    private const int OBSERVATION_HOURS = 3;

    private const int ALERTS_FETCHED_HOURS = 2;

    private const int ALERTS_AHEAD_HOURS = 48;

    private const int WATER_HOURS = 6;

    private const float RED_TIDE_MILES = 10.0;

    private const int RED_TIDE_DAYS = 8;

    /** @var list<CarbonImmutable> */
    private array $fetched = [];

    public function __construct(
        private readonly ConditionsReadingRepository $readings,
        private readonly RedTideSampleRepository $redTide,
    ) {}

    public function forBeach(Beach $beach): BeachConditions
    {
        $this->fetched = [];
        $now = CarbonImmutable::now((string) config('lec.display_timezone'));
        $today = $now->startOfDay();

        $surf = $this->surfZone($beach);
        $tides = $this->tides($beach);
        $site = $beach->waterQualitySite;

        return new BeachConditions(
            beach: $beach,
            weather: $this->weather($beach, $now),
            alerts: $this->alerts($beach, $now),
            today: $surf?->forDate($today),
            tomorrow: $surf?->forDate($today->addDay()),
            tides: $tides,
            nextTides: $tides?->upcoming($now) ?? [],
            water: $this->water($beach, $now),
            uv: $this->uv($beach, $today),
            redTide: $this->redTide($beach, $today),
            waterQualitySite: $site !== null && $site->is_active && $site->missing_since === null ? $site : null,
            flags: self::flags($beach),
            updatedAt: $this->fetched === [] ? null : max($this->fetched),
        );
    }

    /**
     * Today's rip current risk from the beach's surf zone forecast, when known.
     */
    public function ripToday(Beach $beach): ?RipCurrentRisk
    {
        return $this->surfZone($beach)?->forDate(CarbonImmutable::now((string) config('lec.display_timezone'))->startOfDay())?->rip;
    }

    /**
     * Today's rip current risk of each beach, by beach id, with one query for
     * all their surf zones (for lists of beaches).
     *
     * @param  iterable<Beach>  $beaches
     * @return array<int, RipCurrentRisk|null>
     */
    public function ripTodayFor(iterable $beaches): array
    {
        $beaches = collect($beaches);
        $zones = $beaches->pluck('nws_zone')->filter()->unique()->values()->all();
        $readings = $zones === [] ? collect() : $this->readings->findMany(ConditionsKind::SurfZone, $zones)->keyBy('station');
        $today = CarbonImmutable::now((string) config('lec.display_timezone'))->startOfDay();

        return $beaches->mapWithKeys(function (Beach $beach) use ($readings, $today): array {
            $reading = $beach->nws_zone === null ? null : $readings->get($beach->nws_zone);

            return [$beach->id => $reading === null ? null : SurfZoneForecast::fromArray($reading->payload)->forDate($today)?->rip];
        })->all();
    }

    public static function flags(Beach $beach): ?FlagInfo
    {
        $flags = config("lec.flags.{$beach->county->value}");

        return is_array($flags) && is_string($flags['agency'] ?? null)
            ? new FlagInfo($flags['agency'], is_string($flags['url'] ?? null) ? $flags['url'] : null, is_string($flags['text_alert'] ?? null) ? $flags['text_alert'] : null)
            : null;
    }

    /**
     * The observation while it is under 3 hours old; the forecast period while it lasts.
     */
    private function weather(Beach $beach, CarbonImmutable $now): ?WeatherReading
    {
        $key = NwsWeatherImporter::gridpointKey($beach);
        $reading = $key === null ? null : $this->readings->find(ConditionsKind::Weather, $key);

        if ($reading === null) {
            return null;
        }

        $weather = WeatherReading::fromArray($reading->payload);
        $observed = $weather->observedAt !== null && $weather->observedAt->gte($now->subHours(self::OBSERVATION_HOURS));
        $forecast = $weather->today !== null && $weather->today->endsAt->gt($now) ? $weather->today : null;

        if (! $observed && $forecast === null) {
            return null;
        }

        $this->used($reading);

        return $observed ? new WeatherReading(
            $weather->temperatureF, $weather->description, $weather->windMph, $weather->windDirection, $weather->observedAt, $forecast, $weather->station,
        ) : new WeatherReading(null, null, null, null, null, $forecast, $weather->station);
    }

    /**
     * Alerts read in the last 2 hours that are in effect or start within 2 days.
     *
     * @return list<WeatherAlert>
     */
    private function alerts(Beach $beach, CarbonImmutable $now): array
    {
        $reading = $beach->nws_zone === null ? null : $this->readings->find(ConditionsKind::Alerts, $beach->nws_zone);

        if ($reading === null || $reading->fetched_at->lt($now->subHours(self::ALERTS_FETCHED_HOURS))) {
            return [];
        }

        $this->used($reading);
        $horizon = $now->addHours(self::ALERTS_AHEAD_HOURS);

        return array_values(array_filter(
            WeatherAlerts::fromArray($reading->payload)->alerts,
            fn (WeatherAlert $alert): bool => $alert->isCurrent($now) && ($alert->onset === null || $alert->onset->lte($horizon)),
        ));
    }

    private function surfZone(Beach $beach): ?SurfZoneForecast
    {
        $reading = $beach->nws_zone === null ? null : $this->readings->find(ConditionsKind::SurfZone, $beach->nws_zone);

        return $reading === null ? null : SurfZoneForecast::fromArray($this->used($reading)->payload);
    }

    private function tides(Beach $beach): ?TidePredictions
    {
        $reading = $beach->tide_station === null ? null : $this->readings->find(ConditionsKind::Tides, $beach->tide_station);

        return $reading === null ? null : TidePredictions::fromArray($this->used($reading)->payload);
    }

    private function water(Beach $beach, CarbonImmutable $now): ?WaterTemperature
    {
        $reading = $beach->water_temp_station === null ? null : $this->readings->find(ConditionsKind::WaterTemp, $beach->water_temp_station);

        if ($reading === null) {
            return null;
        }

        $water = WaterTemperature::fromArray($reading->payload);

        if ($water->observedAt->lt($now->subHours(self::WATER_HOURS))) {
            return null;
        }

        $this->used($reading);

        return $water;
    }

    private function uv(Beach $beach, CarbonImmutable $today): ?UvForecast
    {
        $reading = $beach->uv_zip === null ? null : $this->readings->find(ConditionsKind::Uv, $beach->uv_zip);

        if ($reading === null) {
            return null;
        }

        $uv = UvForecast::fromArray($reading->payload);

        if ($uv->date->toDateString() !== $today->toDateString()) {
            return null;
        }

        $this->used($reading);

        return $uv;
    }

    private function redTide(Beach $beach, CarbonImmutable $today): ?RedTideSummary
    {
        $sample = $this->redTide->worstNear((float) $beach->latitude, (float) $beach->longitude, self::RED_TIDE_MILES, $today->subDays(self::RED_TIDE_DAYS));

        return $sample === null ? null : new RedTideSummary($sample->level, $sample->sampled_on, $sample->location);
    }

    private function used(ConditionsReading $reading): ConditionsReading
    {
        $this->fetched[] = $reading->fetched_at;

        return $reading;
    }
}
