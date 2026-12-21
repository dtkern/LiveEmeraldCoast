<?php

declare(strict_types=1);

namespace App\Services\Sources;

use App\Exceptions\SourceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Queries an ArcGIS REST layer (FeatureServer or MapServer): the format the
 * state, county and NWS map services share. Coordinates come back as WGS 84.
 * ArcGIS reports errors with HTTP 200 and an `error` key.
 */
final readonly class ArcGisClient
{
    private const int PAGE_SIZE = 1000;

    public function __construct(private SourceHttp $http) {}

    /**
     * Every feature matching the query, following the pages while the layer
     * says its transfer limit was exceeded.
     *
     * @param  array<string, scalar>  $params
     * @return list<array{attributes: array<string, mixed>, geometry: array{x: float, y: float}|null}>
     *
     * @throws SourceException
     */
    public function query(string $layerUrl, array $params): array
    {
        $params += ['f' => 'json', 'outSR' => '4326', 'resultRecordCount' => self::PAGE_SIZE];
        $features = [];

        do {
            $page = $features === [] ? $params : ['resultOffset' => count($features)] + $params;
            $body = $this->fetch(rtrim($layerUrl, '/').'/query', $page);

            foreach ($body['features'] ?? [] as $feature) {
                $features[] = self::feature(is_array($feature) ? $feature : []);
            }

            $more = ($body['exceededTransferLimit'] ?? false) === true && ($body['features'] ?? []) !== [];
        } while ($more);

        return $features;
    }

    /**
     * @param  array<string, scalar>  $params
     * @return array<string, mixed>
     */
    private function fetch(string $url, array $params): array
    {
        try {
            $response = $this->http->client()->get($url, $params);
        } catch (RequestException $exception) {
            throw new SourceException("ArcGIS HTTP {$exception->response->status()}", previous: $exception);
        } catch (ConnectionException $exception) {
            throw new SourceException("ArcGIS could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new SourceException('ArcGIS answered something other than JSON.');
        }

        if (isset($body['error']) && is_array($body['error'])) {
            $code = $body['error']['code'] ?? '?';
            $message = $body['error']['message'] ?? 'unknown';

            throw new SourceException("ArcGIS error {$code}: {$message}");
        }

        return $body;
    }

    /**
     * @param  array<array-key, mixed>  $feature
     * @return array{attributes: array<string, mixed>, geometry: array{x: float, y: float}|null}
     */
    private static function feature(array $feature): array
    {
        $attributes = is_array($feature['attributes'] ?? null) ? $feature['attributes'] : [];
        $geometry = $feature['geometry'] ?? null;
        $point = is_array($geometry) && is_numeric($geometry['x'] ?? null) && is_numeric($geometry['y'] ?? null)
            ? ['x' => (float) $geometry['x'], 'y' => (float) $geometry['y']]
            : null;

        /** @var array<string, mixed> $attributes */
        return ['attributes' => $attributes, 'geometry' => $point];
    }
}
