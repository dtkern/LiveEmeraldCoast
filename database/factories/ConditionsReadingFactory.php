<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\Conditions\ForecastPeriod;
use App\Data\Conditions\SurfZoneDay;
use App\Data\Conditions\SurfZoneForecast;
use App\Data\Conditions\TideEvent;
use App\Data\Conditions\TidePredictions;
use App\Data\Conditions\UvForecast;
use App\Data\Conditions\WaterTemperature;
use App\Data\Conditions\WeatherAlert;
use App\Data\Conditions\WeatherAlerts;
use App\Data\Conditions\WeatherReading;
use App\Enums\ConditionsKind;
use App\Enums\RipCurrentRisk;
use App\Models\ConditionsReading;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Readings built with their DTO's toArray(), so the payload is what an
 * importer writes. Defaults to a mild Destin afternoon.
 *
 * @extends Factory<ConditionsReading>
 */
final class ConditionsReadingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => ConditionsKind::Weather,
            'station' => 'MOB/111,57',
            'payload' => self::weatherPayload(68, null),
            'fetched_at' => now(),
        ];
    }

    public function weather(string $station, ?int $temperatureF = 68, ?CarbonInterface $observedAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => ConditionsKind::Weather,
            'station' => $station,
            'payload' => self::weatherPayload($temperatureF, $observedAt),
        ]);
    }

    /**
     * @param  list<WeatherAlert>  $alerts
     */
    public function alerts(string $zone, array $alerts): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => ConditionsKind::Alerts,
            'station' => $zone,
            'payload' => (new WeatherAlerts($alerts))->toArray(),
        ]);
    }

    /**
     * A surf zone forecast issued on the date, one day per risk.
     *
     * @param  list<RipCurrentRisk>  $days
     */
    public function surfZone(string $zone, string $issuedOn, array $days): static
    {
        $periods = ['Today', 'Tomorrow'];

        return $this->state(fn (array $attributes): array => [
            'kind' => ConditionsKind::SurfZone,
            'station' => $zone,
            'payload' => (new SurfZoneForecast($zone, CarbonImmutable::parse($issuedOn), array_map(
                fn (RipCurrentRisk $rip, int $index): SurfZoneDay => new SurfZoneDay($periods[$index] ?? 'Later', $rip, 'Around 1 foot.', 'Moderate', 'in the upper 50s'),
                $days,
                array_keys($days),
            )))->toArray(),
        ]);
    }

    /**
     * @param  list<TideEvent>  $events
     */
    public function tides(string $station, array $events): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => ConditionsKind::Tides,
            'station' => $station,
            'payload' => (new TidePredictions($station, (string) config("lec.stations.tide.{$station}.name", $station), $events))->toArray(),
        ]);
    }

    public function waterTemp(string $station, float $fahrenheit, ?CarbonInterface $observedAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => ConditionsKind::WaterTemp,
            'station' => $station,
            'payload' => (new WaterTemperature(
                $station,
                (string) config("lec.stations.water_temp.{$station}.name", $station),
                $fahrenheit,
                CarbonImmutable::instance($observedAt ?? now()),
            ))->toArray(),
        ]);
    }

    public function uv(string $zip, int $index, string $date): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => ConditionsKind::Uv,
            'station' => $zip,
            'payload' => (new UvForecast($zip, $index, CarbonImmutable::parse($date)))->toArray(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function weatherPayload(?int $temperatureF, ?CarbonInterface $observedAt): array
    {
        $observed = CarbonImmutable::instance($observedAt ?? now());

        return (new WeatherReading(
            temperatureF: $temperatureF,
            description: 'Partly Cloudy',
            windMph: 8,
            windDirection: 'SE',
            observedAt: $observed,
            today: new ForecastPeriod('Today', 72, 'Partly Sunny', true, $observed->startOfDay()->addHours(12), $observed->startOfDay()->addHours(24)),
            station: 'KDTS',
        ))->toArray();
    }
}
