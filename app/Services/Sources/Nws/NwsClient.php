<?php

declare(strict_types=1);

namespace App\Services\Sources\Nws;

use App\Data\NwsPoint;
use App\Exceptions\SourceException;
use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * The National Weather Service API (api.weather.gov): grid points,
 * observations, forecasts and alerts. NWS wants coordinates with at most
 * four decimals.
 */
final readonly class NwsClient
{
    public const string BASE_URL = 'https://api.weather.gov';

    public function __construct(private SourceHttp $http) {}

    public function point(float $latitude, float $longitude): NwsPoint
    {
        $properties = $this->properties($this->get('/points/'.self::coordinate($latitude).','.self::coordinate($longitude)));
        $zoneUrl = (string) ($properties['forecastZone'] ?? '');

        if (! isset($properties['gridId'], $properties['gridX'], $properties['gridY']) || $zoneUrl === '') {
            throw new SourceException('NWS returned a point without a forecast grid.');
        }

        return new NwsPoint(
            office: (string) $properties['gridId'],
            gridX: (int) $properties['gridX'],
            gridY: (int) $properties['gridY'],
            zone: basename($zoneUrl),
            stationsUrl: (string) ($properties['observationStations'] ?? ''),
        );
    }

    public function nearestStation(NwsPoint $point): ?string
    {
        $body = $this->get($point->stationsUrl, ['limit' => 3]);
        $first = $body['features'][0]['properties']['stationIdentifier'] ?? null;

        return is_string($first) && $first !== '' ? $first : null;
    }

    /**
     * @return array<string, mixed> the observation's properties
     */
    public function latestObservation(string $station): array
    {
        return $this->properties($this->get('/stations/'.rawurlencode($station).'/observations/latest'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forecastPeriods(string $office, int $gridX, int $gridY): array
    {
        $periods = $this->properties($this->get("/gridpoints/{$office}/{$gridX},{$gridY}/forecast"))['periods'] ?? [];

        return is_array($periods) ? array_values(array_filter($periods, is_array(...))) : [];
    }

    /**
     * The active alerts of the zones, each with its properties.
     *
     * @param  list<string>  $zones
     * @return list<array<string, mixed>>
     */
    public function activeAlerts(array $zones): array
    {
        $features = $this->get('/alerts/active', ['zone' => implode(',', $zones)])['features'] ?? null;

        if (! is_array($features)) {
            throw new SourceException('NWS answered the alerts without a feature list.');
        }

        $alerts = [];

        foreach ($features as $feature) {
            if (is_array($feature) && is_array($feature['properties'] ?? null)) {
                $alerts[] = $feature['properties'];
            }
        }

        return $alerts;
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     *
     * @throws SourceException
     */
    private function get(string $pathOrUrl, array $query = []): array
    {
        $url = str_starts_with($pathOrUrl, 'https://') ? $pathOrUrl : self::BASE_URL.$pathOrUrl;

        try {
            $body = $this->http->client()->get($url, $query)->json();
        } catch (RequestException $exception) {
            throw new SourceException("NWS HTTP {$exception->response->status()}", previous: $exception);
        } catch (ConnectionException $exception) {
            throw new SourceException("NWS could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        if (! is_array($body)) {
            throw new SourceException('NWS answered something other than JSON.');
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function properties(array $body): array
    {
        return is_array($body['properties'] ?? null) ? $body['properties'] : [];
    }

    private static function coordinate(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
