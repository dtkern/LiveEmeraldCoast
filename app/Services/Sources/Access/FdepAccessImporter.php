<?php

declare(strict_types=1);

namespace App\Services\Sources\Access;

use App\Actions\BeachAccessPoint\MarkDuplicateAccessPointsAction;
use App\Contracts\Importer;
use App\Data\AccessPointData;
use App\Data\ImportResult;
use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Enums\ImportSource;
use App\Services\Beaches\AccessPointSync;
use App\Services\Sources\ArcGisClient;

/**
 * The Florida DEP statewide beach access layer, for the five counties of
 * the coast. Amenities the state left blank stay unknown.
 */
final readonly class FdepAccessImporter implements Importer
{
    public const string LAYER = 'https://ca.dep.state.fl.us/arcgis/rest/services/OpenData/AQUATIC_PRESERVES/MapServer/1';

    private const array COUNTIES = ['Bay', 'Walton', 'Okaloosa', 'Santa Rosa', 'Escambia'];

    /**
     * Points created hidden: bay or sound side, or closed to the public.
     * Crooked Island (Tyndall AFB), Big Lagoon State Park, Quietwater Beach,
     * Mattie M. Kelly Park and the Okaloosa area of the National Seashore.
     */
    public const array HIDDEN_BY_DEFAULT = ['31BA046000', '35ES053000', '35ES037000', '33OK014000', '33OK017000'];

    public function __construct(
        private ArcGisClient $arcGis,
        private AccessPointSync $sync,
        private MarkDuplicateAccessPointsAction $markDuplicates,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::FdepAccess;
    }

    public function import(): ImportResult
    {
        $features = $this->arcGis->query(self::LAYER, [
            'where' => "COUNTY IN ('".implode("','", self::COUNTIES)."')",
            'outFields' => '*',
            'orderByFields' => 'OBJECTID',
        ]);

        usort($features, fn (array $a, array $b): int => (int) ($a['attributes']['OBJECTID'] ?? 0) <=> (int) ($b['attributes']['OBJECTID'] ?? 0));

        $incoming = [];
        $warnings = [];
        $seen = [];

        foreach ($features as $feature) {
            $attributes = $feature['attributes'];

            if (! in_array(trim((string) ($attributes['COUNTY'] ?? '')), self::COUNTIES, true)) {
                continue;
            }

            $data = self::map($attributes, $feature['geometry']);

            if ($data === null) {
                $warnings[] = 'Skipped '.self::text($attributes['STATE_ID'] ?? null).': no coordinates';

                continue;
            }

            if (isset($seen[$data->externalId])) {
                $data = $data->withExternalId($data->externalId.'-'.self::text($attributes['OBJECTID'] ?? null));
            }

            $seen[$data->externalId] = true;
            $incoming[] = $data;
        }

        $result = $this->sync->sync(AccessPointSource::Fdep, $incoming, self::HIDDEN_BY_DEFAULT);
        $this->markDuplicates->execute();

        return new ImportResult($result->created, $result->updated, $result->hidden, $result->unchanged, $warnings);
    }

    /**
     * One DEP record, or null when it has no coordinates or no coast county.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array{x: float, y: float}|null  $geometry
     */
    public static function map(array $attributes, ?array $geometry): ?AccessPointData
    {
        $latitude = $geometry['y'] ?? (is_numeric($attributes['Y_LATITUDE'] ?? null) ? (float) $attributes['Y_LATITUDE'] : null);
        $longitude = $geometry['x'] ?? (is_numeric($attributes['X_LONGITUDE'] ?? null) ? (float) $attributes['X_LONGITUDE'] : null);
        $county = County::tryFrom(str_replace(' ', '_', mb_strtolower(trim(self::text($attributes['COUNTY'] ?? null)))));
        $stateId = self::text($attributes['STATE_ID'] ?? null);

        if ($latitude === null || $longitude === null || $county === null || $stateId === '') {
            return null;
        }

        $areaName = self::optional($attributes['BEACH_OR_CITY_NAME'] ?? null);
        $spaces = $attributes['NUMBER_OF_SPACES'] ?? null;

        return new AccessPointData(
            externalId: $stateId,
            name: self::optional($attributes['ACCESS_NAME'] ?? null) ?? $areaName ?? $stateId,
            areaName: $areaName,
            accessNumber: null,
            isRegional: null,
            address: self::optional($attributes['LOCATION_ADDRESS'] ?? null),
            county: $county,
            latitude: (float) $latitude,
            longitude: (float) $longitude,
            hasParking: self::yesNo($attributes['REGULAR_PARKING'] ?? null),
            parkingSpaces: is_numeric($spaces) && (int) $spaces > 0 ? (int) $spaces : null,
            parkingFee: self::yesNo($attributes['PARKING_FEE'] ?? null),
            hasRestrooms: self::yesNo($attributes['RESTROOM'] ?? null),
            hasShowers: self::yesNo($attributes['SHOWER'] ?? null),
            hasWalkover: self::yesNo($attributes['BOARDWALK_TRAIL'] ?? null),
            isAda: self::yesNo($attributes['ADA_ACCESSIBLE'] ?? null),
            hasLifeguard: self::yesNo($attributes['LIFEGUARD'] ?? null),
            allowsDogs: self::yesNo($attributes['PETS_ALLOWED'] ?? null),
        );
    }

    /**
     * "Yes" → true, "No" → false, anything else (the state leaves a space) → unknown.
     */
    private static function yesNo(mixed $value): ?bool
    {
        return match (mb_strtolower(trim(self::text($value)))) {
            'yes' => true,
            'no' => false,
            default => null,
        };
    }

    private static function optional(mixed $value): ?string
    {
        $text = trim(self::text($value));

        return $text === '' ? null : $text;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
