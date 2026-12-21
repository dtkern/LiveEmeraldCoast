<?php

declare(strict_types=1);

namespace App\Actions\Beach;

use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Support\Distance;

/**
 * Gives a beach the nearest tide station, water temperature station and UV
 * ZIP of `config/lec/stations.php` where it has none.
 */
final readonly class LinkBeachStationsAction
{
    private const array FIELDS = [
        'tide_station' => 'tide',
        'water_temp_station' => 'water_temp',
        'uv_zip' => 'uv_zips',
    ];

    public function __construct(private BeachRepository $beaches) {}

    public function execute(Beach $beach): Beach
    {
        $attributes = [];

        foreach (self::FIELDS as $field => $list) {
            if ($beach->{$field} === null || $beach->{$field} === '') {
                $attributes[$field] = self::nearest($list, (float) $beach->latitude, (float) $beach->longitude);
            }
        }

        return $attributes === [] ? $beach : $this->beaches->update($beach, $attributes);
    }

    /**
     * The keys of a station list (strings, though PHP stores numeric keys as integers).
     *
     * @return list<string>
     */
    public static function keys(string $list): array
    {
        return array_map(strval(...), array_keys(self::stations($list)));
    }

    /**
     * "Name (key)" by key, for the dashboard.
     *
     * @return array<string, string>
     */
    public static function options(string $list): array
    {
        $options = [];

        foreach (self::stations($list) as $key => $station) {
            $options[(string) $key] = "{$station['name']} ({$key})";
        }

        return $options;
    }

    private static function nearest(string $list, float $latitude, float $longitude): ?string
    {
        $best = null;
        $bestMiles = INF;

        foreach (self::stations($list) as $key => $station) {
            $miles = Distance::miles($latitude, $longitude, $station['latitude'], $station['longitude']);

            if ($miles < $bestMiles) {
                $best = (string) $key;
                $bestMiles = $miles;
            }
        }

        return $best;
    }

    /**
     * @return array<int|string, array{name: string, latitude: float, longitude: float}>
     */
    private static function stations(string $list): array
    {
        /** @var array<int|string, array{name: string, latitude: float, longitude: float}> */
        return config("lec.stations.{$list}", []);
    }
}
