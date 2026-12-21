<?php

declare(strict_types=1);

namespace App\Services\Sources\Noaa;

use App\Exceptions\SourceException;
use App\Services\Sources\SourceHttp;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * NOAA CO-OPS (Tides and Currents) data API. Times are asked for in GMT,
 * heights in feet and temperatures in °F. CO-OPS answers errors with HTTP
 * 200 and an `error.message`.
 */
final readonly class CoopsClient
{
    public const string URL = 'https://api.tidesandcurrents.noaa.gov/api/prod/datagetter';

    public function __construct(private SourceHttp $http) {}

    /**
     * Three days of high and low tides from the start of `$from`'s UTC day.
     *
     * @return list<array{t: string, v: string, type: string}>
     */
    public function hiLoPredictions(string $station, CarbonImmutable $from): array
    {
        $body = $this->get([
            'product' => 'predictions',
            'interval' => 'hilo',
            'datum' => 'MLLW',
            'station' => $station,
            'begin_date' => $from->utc()->format('Ymd'),
            'range' => 72,
        ]);

        $predictions = [];

        foreach (is_array($body['predictions'] ?? null) ? $body['predictions'] : [] as $row) {
            if (is_array($row) && is_string($row['t'] ?? null) && is_numeric($row['v'] ?? null) && in_array($row['type'] ?? null, ['H', 'L'], true)) {
                $predictions[] = ['t' => $row['t'], 'v' => (string) $row['v'], 'type' => $row['type']];
            }
        }

        if ($predictions === []) {
            throw new SourceException('CO-OPS returned no tide predictions.');
        }

        return $predictions;
    }

    /**
     * @return array{t: string, v: string}
     */
    public function latestWaterTemperature(string $station): array
    {
        $row = $this->get(['product' => 'water_temperature', 'date' => 'latest', 'station' => $station])['data'][0] ?? null;

        if (! is_array($row) || ! is_string($row['t'] ?? null) || ! is_numeric($row['v'] ?? null)) {
            throw new SourceException('CO-OPS returned no water temperature.');
        }

        return ['t' => $row['t'], 'v' => (string) $row['v']];
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    private function get(array $query): array
    {
        try {
            $body = $this->http->client()->get(self::URL, $query + [
                'time_zone' => 'gmt',
                'units' => 'english',
                'format' => 'json',
                'application' => 'LiveEmeraldCoast',
            ])->json();
        } catch (RequestException $exception) {
            throw new SourceException("CO-OPS HTTP {$exception->response->status()}", previous: $exception);
        } catch (ConnectionException $exception) {
            throw new SourceException("CO-OPS could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        if (! is_array($body)) {
            throw new SourceException('CO-OPS answered something other than JSON.');
        }

        if (is_array($body['error'] ?? null)) {
            throw new SourceException(trim((string) ($body['error']['message'] ?? 'CO-OPS error')));
        }

        return $body;
    }
}
