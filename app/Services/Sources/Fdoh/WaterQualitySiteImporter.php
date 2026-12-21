<?php

declare(strict_types=1);

namespace App\Services\Sources\Fdoh;

use App\Actions\Beach\LinkBeachWaterQualitySiteAction;
use App\Contracts\Importer;
use App\Data\ImportResult;
use App\Enums\County;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Models\WaterQualitySite;
use App\Repositories\BeachRepository;
use App\Repositories\WaterQualitySiteRepository;
use App\Services\Sources\ArcGisClient;

/**
 * The Florida Department of Health's beach sampling sites of the five
 * coast counties, and each visible beach's nearest active one. The test
 * results stay on FDOH's pages (their robots.txt forbids fetching them):
 * the beach page links to `results_url`.
 */
final readonly class WaterQualitySiteImporter implements Importer
{
    public const string LAYER = 'https://services1.arcgis.com/CY1LXxl9zlJeBuRZ/arcgis/rest/services/FloridaBeachSamplingPoints/FeatureServer/0';

    private const int GUARD_MINIMUM = 10;

    public function __construct(
        private ArcGisClient $arcGis,
        private WaterQualitySiteRepository $sites,
        private BeachRepository $beaches,
        private LinkBeachWaterQualitySiteAction $link,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::FdohSites;
    }

    public function import(): ImportResult
    {
        $features = $this->arcGis->query(self::LAYER, [
            'where' => "County IN ('Bay','Walton','Okaloosa','Santa Rosa','Escambia')",
            'outFields' => '*',
        ]);

        $incoming = [];
        $warnings = [];

        foreach ($features as $feature) {
            $values = self::map($feature['attributes']);

            if ($values === null) {
                $warnings[] = 'Skipped '.self::text($feature['attributes']['STORET_Sta'] ?? null).': no station, county or coordinates';

                continue;
            }

            $incoming[$values['station_id']] = $values;
        }

        $onFile = $this->sites->all()->keyBy('station_id');
        $active = $onFile->whereNull('missing_since');

        if ($active->count() >= self::GUARD_MINIMUM && count($incoming) < $active->count() / 2) {
            throw SourceException::badResponse(ImportSource::FdohSites, sprintf(
                'returned %d sampling sites, fewer than half of the %d on file. Nothing was changed.',
                count($incoming),
                $active->count(),
            ));
        }

        $created = $updated = $unchanged = $hidden = 0;

        foreach ($incoming as $stationId => $values) {
            $site = $onFile->get($stationId);
            $values['missing_since'] = null;

            if (! $site instanceof WaterQualitySite) {
                $this->sites->create($values);
                $created++;
            } elseif ((clone $site)->fill($values)->isDirty()) {
                $this->sites->update($site, $values);
                $updated++;
            } else {
                $unchanged++;
            }
        }

        foreach ($active as $stationId => $site) {
            if (! isset($incoming[$stationId])) {
                $this->sites->update($site, ['missing_since' => now()]);
                $hidden++;
            }
        }

        foreach ($this->beaches->visible() as $beach) {
            $this->link->execute($beach);
        }

        return new ImportResult($created, $updated, $hidden, $unchanged, $warnings);
    }

    /**
     * One FDOH record as the site's columns, or null when it lacks a station,
     * a coast county or coordinates. The coordinates in `Link` win over the
     * `SPLat`/`SPLong` attributes, which have known errors.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    public static function map(array $attributes): ?array
    {
        $stationId = trim(self::text($attributes['STORET_Sta'] ?? null));
        $county = County::tryFrom(str_replace(' ', '_', mb_strtolower(trim(self::text($attributes['County'] ?? null)))));
        $link = trim(self::text($attributes['Link'] ?? null));

        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $fromLink = is_numeric($query['SPLat'] ?? null) && is_numeric($query['SPLong'] ?? null);
        $latitude = $fromLink ? (float) $query['SPLat'] : (is_numeric($attributes['SPLat'] ?? null) ? (float) $attributes['SPLat'] : null);
        $longitude = $fromLink ? (float) $query['SPLong'] : (is_numeric($attributes['SPLong'] ?? null) ? (float) $attributes['SPLong'] : null);

        // The link becomes an href on the beach page: only a web address (or none) will do.
        if ($stationId === '' || $county === null || $latitude === null || $longitude === null || ($link !== '' && preg_match('#^https?://#i', $link) !== 1)) {
            return null;
        }

        return [
            'station_id' => mb_substr($stationId, 0, 32),
            'name' => mb_substr(ucwords(mb_strtolower(trim(self::text($attributes['SPLocation'] ?? null)))), 0, 120),
            'county' => $county,
            'latitude' => round($latitude, 7),
            'longitude' => round($longitude, 7),
            'is_active' => self::text($attributes['Active'] ?? null) === 'Yes',
            'results_url' => mb_substr($link, 0, 500),
        ];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
