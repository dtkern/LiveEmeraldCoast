<?php

declare(strict_types=1);

namespace App\Services\Sources\Fwc;

use App\Contracts\Importer;
use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Enums\RedTideLevel;
use App\Repositories\RedTideSampleRepository;
use App\Services\Sources\ArcGisClient;
use Carbon\CarbonImmutable;

/**
 * FWC's red tide samples of the last eight days between Perdido Key and
 * St. Joseph Bay. Samples are kept 30 days.
 */
final readonly class RedTideImporter implements Importer
{
    public const string LAYER = 'https://services2.arcgis.com/z6TmTIyYXEYhuNM0/arcgis/rest/services/HAB_Current_Web_Layer/FeatureServer/0';

    private const int KEEP_DAYS = 30;

    public function __construct(
        private ArcGisClient $arcGis,
        private RedTideSampleRepository $samples,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::FwcRedTide;
    }

    public function import(): ImportResult
    {
        $features = $this->arcGis->query(self::LAYER, [
            'where' => 'SAMPLE_DATE >= CURRENT_TIMESTAMP - 8',
            'geometry' => '-87.6,29.8,-85.3,30.7',
            'geometryType' => 'esriGeometryEnvelope',
            'inSR' => '4326',
            'spatialRel' => 'esriSpatialRelIntersects',
            'outFields' => 'HAB_ID,SAMPLE_DATE,LOCATION,LATITUDE,LONGITUDE,Abundance,County',
        ]);

        $created = $updated = $unchanged = 0;
        $warnings = [];

        foreach ($features as $feature) {
            $attributes = $feature['attributes'];
            $habId = trim(self::text($attributes['HAB_ID'] ?? null));
            $abundance = self::text($attributes['Abundance'] ?? null);
            $level = RedTideLevel::fromAbundance($abundance);
            $latitude = $feature['geometry']['y'] ?? (is_numeric($attributes['LATITUDE'] ?? null) ? (float) $attributes['LATITUDE'] : null);
            $longitude = $feature['geometry']['x'] ?? (is_numeric($attributes['LONGITUDE'] ?? null) ? (float) $attributes['LONGITUDE'] : null);

            if ($habId === '' || ! is_numeric($attributes['SAMPLE_DATE'] ?? null) || $latitude === null || $longitude === null) {
                $warnings[] = "Skipped {$habId}: no date or coordinates";

                continue;
            }

            if ($level === null) {
                $warnings[] = "Skipped {$habId}: unknown abundance \"{$abundance}\"";

                continue;
            }

            $values = [
                'sampled_on' => CarbonImmutable::createFromTimestampMs((int) $attributes['SAMPLE_DATE'], 'America/New_York')->toDateString(),
                'location' => mb_substr(trim(self::text($attributes['LOCATION'] ?? null)), 0, 160),
                'county' => mb_substr(trim(self::text($attributes['County'] ?? null)), 0, 32),
                'latitude' => round((float) $latitude, 7),
                'longitude' => round((float) $longitude, 7),
                'level' => $level,
            ];

            $sample = $this->samples->findByHabId($habId);

            if ($sample === null) {
                $this->samples->create(['hab_id' => $habId] + $values);
                $created++;
            } elseif ((clone $sample)->fill($values)->isDirty()) {
                $this->samples->update($sample, $values);
                $updated++;
            } else {
                $unchanged++;
            }
        }

        $deleted = $this->samples->deleteSampledBefore(CarbonImmutable::now('America/Chicago')->subDays(self::KEEP_DAYS));

        return new ImportResult($created, $updated, $deleted, $unchanged, $warnings);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
