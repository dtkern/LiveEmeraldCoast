<?php

declare(strict_types=1);

namespace App\Services\Sources\Nws;

use App\Exceptions\SourceException;
use App\Services\Sources\ArcGisClient;

/**
 * The NWS beach forecast map service (experimental): one row per surf zone
 * and day from the Mobile and Tallahassee offices.
 */
final readonly class BeachForecastClient
{
    public const string SERVICE = 'https://mapservices.weather.noaa.gov/vector/rest/services/outlooks/marine_beachforecast_summary/FeatureServer';

    public function __construct(private ArcGisClient $arcGis) {}

    /**
     * The rows of a day: layer 0 is day 1, layer 1 day 2.
     *
     * @return list<array<string, mixed>>
     *
     * @throws SourceException
     */
    public function day(int $layer): array
    {
        $features = $this->arcGis->query(self::SERVICE.'/'.$layer, [
            'where' => "siteid IN ('mob','tae')",
            'outFields' => '*',
            'returnGeometry' => 'false',
        ]);

        return array_map(fn (array $feature): array => $feature['attributes'], $features);
    }
}
