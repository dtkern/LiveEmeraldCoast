<?php

declare(strict_types=1);

namespace App\Services\Sources\Nws;

use App\Actions\Beach\LinkBeachToNwsAction;
use App\Contracts\Importer;
use App\Data\Conditions\ForecastPeriod;
use App\Data\Conditions\WeatherReading;
use App\Data\ImportResult;
use App\Enums\ConditionsKind;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Repositories\ConditionsReadingRepository;
use App\Support\Units;
use Carbon\CarbonImmutable;

/**
 * The weather of every visible beach: its gridpoint's nearest station's
 * latest observation and the forecast periods that have not ended. Beaches
 * sharing a gridpoint share one reading. Beaches are linked to NWS first
 * when they never were, or not in 30 days.
 */
final readonly class NwsWeatherImporter implements Importer
{
    private const int RELINK_AFTER_DAYS = 30;

    public function __construct(
        private NwsClient $nws,
        private BeachRepository $beaches,
        private ConditionsReadingRepository $readings,
        private LinkBeachToNwsAction $link,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::NwsWeather;
    }

    public function import(): ImportResult
    {
        $warnings = [];
        $gridpoints = [];

        foreach ($this->beaches->visible() as $beach) {
            if ($beach->nws_linked_at === null || $beach->nws_linked_at->lt(now()->subDays(self::RELINK_AFTER_DAYS))) {
                try {
                    $beach = $this->link->execute($beach);

                    if ($beach->nws_zone === null) {
                        $warnings[] = "{$beach->name}: NWS puts its center offshore, so it gets no alerts or surf forecast. Move the center onto the sand.";
                    }
                } catch (SourceException $exception) {
                    $warnings[] = "Could not link {$beach->name}: {$exception->getMessage()}";
                }
            }

            $key = self::gridpointKey($beach);

            if ($key !== null) {
                $gridpoints[$key] ??= $beach;
            }
        }

        $written = 0;
        $failures = [];

        foreach ($gridpoints as $key => $beach) {
            try {
                $this->readings->put(ConditionsKind::Weather, $key, $this->read($beach)->toArray());
                $written++;
            } catch (SourceException $exception) {
                $failures[] = "{$key}: {$exception->getMessage()}";
            }
        }

        if ($gridpoints !== [] && $written === 0) {
            throw SourceException::badResponse(ImportSource::NwsWeather, 'every gridpoint failed ('.implode('; ', $failures).')');
        }

        return new ImportResult(updated: $written, warnings: [...$warnings, ...$failures]);
    }

    /**
     * `{office}/{x},{y}`, the key a gridpoint's weather is stored under.
     */
    public static function gridpointKey(Beach $beach): ?string
    {
        if ($beach->nws_office === null || $beach->nws_grid_x === null || $beach->nws_grid_y === null) {
            return null;
        }

        return "{$beach->nws_office}/{$beach->nws_grid_x},{$beach->nws_grid_y}";
    }

    private function read(Beach $beach): WeatherReading
    {
        $station = (string) $beach->nws_station;
        $observation = $station === '' ? [] : $this->nws->latestObservation($station);
        $periods = $this->nws->forecastPeriods((string) $beach->nws_office, (int) $beach->nws_grid_x, (int) $beach->nws_grid_y);

        if ($observation === [] && $periods === []) {
            throw new SourceException('NWS answered with neither an observation nor a forecast.');
        }

        $upcoming = self::upcomingPeriods($periods);

        return new WeatherReading(
            temperatureF: Units::fahrenheit(self::measured($observation, 'temperature')),
            description: self::text($observation['textDescription'] ?? null),
            windMph: Units::mph(self::measured($observation, 'windSpeed')),
            windDirection: Units::compass(self::measured($observation, 'windDirection')),
            observedAt: is_string($observation['timestamp'] ?? null) ? CarbonImmutable::parse($observation['timestamp'])->utc() : null,
            today: $upcoming[0] ?? null,
            station: $station,
            periods: $upcoming,
        );
    }

    /**
     * The forecast periods that have not ended, in order, at most 14 (NWS's
     * seven days): the first is the current one.
     *
     * @param  list<array<string, mixed>>  $periods
     * @return list<ForecastPeriod>
     */
    private static function upcomingPeriods(array $periods): array
    {
        $upcoming = [];

        foreach ($periods as $period) {
            if (! is_string($period['endTime'] ?? null) || ! is_string($period['startTime'] ?? null) || ! is_numeric($period['temperature'] ?? null)) {
                continue;
            }

            $endsAt = CarbonImmutable::parse($period['endTime'])->utc();

            if ($endsAt->gt(now()) && count($upcoming) < 14) {
                $upcoming[] = new ForecastPeriod(
                    name: (string) ($period['name'] ?? ''),
                    temperatureF: (int) $period['temperature'],
                    shortForecast: (string) ($period['shortForecast'] ?? ''),
                    isDaytime: (bool) ($period['isDaytime'] ?? true),
                    startsAt: CarbonImmutable::parse($period['startTime'])->utc(),
                    endsAt: $endsAt,
                );
            }
        }

        return $upcoming;
    }

    /**
     * An observed quantity (`{value, unitCode}`), null when the sensor sent none.
     *
     * @param  array<string, mixed>  $observation
     */
    private static function measured(array $observation, string $field): ?float
    {
        $value = is_array($observation[$field] ?? null) ? ($observation[$field]['value'] ?? null) : null;

        return is_numeric($value) ? (float) $value : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
