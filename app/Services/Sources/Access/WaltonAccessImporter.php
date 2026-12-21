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
 * Walton County's own beach access layer: the numbered accesses of the
 * signs ("Beach Access - 18: Santa Clara Street"), regional or neighborhood.
 * Emergency vehicle accesses are left out.
 */
final readonly class WaltonAccessImporter implements Importer
{
    public const string LAYER = 'https://services1.arcgis.com/TaXHPwWfIMuzJ7Ov/ArcGIS/rest/services/EnerGov_Additional/FeatureServer/26';

    private const string NAME_PATTERN = '/^(?:Beach|Bay) Access\s*-\s*([0-9A-Z]*)\s*:\s*(.+)$/i';

    public function __construct(
        private ArcGisClient $arcGis,
        private AccessPointSync $sync,
        private MarkDuplicateAccessPointsAction $markDuplicates,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::WaltonAccess;
    }

    public function import(): ImportResult
    {
        $features = $this->arcGis->query(self::LAYER, [
            'where' => "AccessType='BEACH' AND TYPE<>'EVA'",
            'outFields' => '*',
            'orderByFields' => 'OBJECTID',
        ]);

        $incoming = [];
        $warnings = [];

        foreach ($features as $feature) {
            $data = self::map($feature['attributes'], $feature['geometry']);

            if ($data === null) {
                $warnings[] = 'Skipped '.self::text($feature['attributes']['GlobalID'] ?? null).': no coordinates';

                continue;
            }

            $incoming[] = $data;
        }

        $result = $this->sync->sync(AccessPointSource::Walton, $incoming);
        $this->markDuplicates->execute();

        return new ImportResult($result->created, $result->updated, $result->hidden, $result->unchanged, $warnings);
    }

    /**
     * One county record, or null without a geometry (its X_Coord/Y_Coord are
     * degrees-minutes-seconds text and are not used).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array{x: float, y: float}|null  $geometry
     */
    public static function map(array $attributes, ?array $geometry): ?AccessPointData
    {
        $globalId = trim(self::text($attributes['GlobalID'] ?? null));

        if ($geometry === null || $globalId === '') {
            return null;
        }

        $fullName = trim(self::text($attributes['NAME'] ?? null));
        $number = null;
        $name = $fullName;

        if (preg_match(self::NAME_PATTERN, $fullName, $matches) === 1) {
            $number = $matches[1] === '' ? null : $matches[1];
            $name = trim($matches[2]);
        }

        $address = trim(self::text($attributes['LOCATION'] ?? null));

        return new AccessPointData(
            externalId: $globalId,
            name: $name === '' ? $globalId : $name,
            areaName: null,
            accessNumber: $number,
            isRegional: self::text($attributes['TYPE'] ?? null) === 'Regional',
            address: $address === '' ? null : $address,
            county: County::Walton,
            latitude: $geometry['y'],
            longitude: $geometry['x'],
            hasParking: self::yesNo($attributes['Parking'] ?? null),
            parkingSpaces: null,
            parkingFee: null,
            hasRestrooms: self::yesNo($attributes['Bathrooms'] ?? null),
            hasShowers: null,
            hasWalkover: null,
            isAda: self::yesNo($attributes['ADA'] ?? null),
            hasLifeguard: self::yesNo($attributes['Lifeguard'] ?? null),
            allowsDogs: null,
        );
    }

    /**
     * "Y" → true, "N" → false, "NA" or empty → unknown.
     */
    private static function yesNo(mixed $value): ?bool
    {
        return match (mb_strtoupper(trim(self::text($value)))) {
            'Y' => true,
            'N' => false,
            default => null,
        };
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
