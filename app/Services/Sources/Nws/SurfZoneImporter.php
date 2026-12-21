<?php

declare(strict_types=1);

namespace App\Services\Sources\Nws;

use App\Contracts\Importer;
use App\Data\Conditions\SurfZoneDay;
use App\Data\Conditions\SurfZoneForecast;
use App\Data\ImportResult;
use App\Enums\ConditionsKind;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Repositories\ConditionsReadingRepository;
use Carbon\CarbonImmutable;

/**
 * Today's and tomorrow's surf zone forecast of the coast's zones (rip
 * current risk, surf height, UV and water temperature outlook), one reading
 * per zone. Rows other than `flzNNN` (the FL_NOSRF filler, the split
 * FLZ114 rows) are left out.
 */
final readonly class SurfZoneImporter implements Importer
{
    private const string ZONE_PATTERN = '/^flz\d{3}$/';

    public function __construct(
        private BeachForecastClient $client,
        private ConditionsReadingRepository $readings,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::NwsSurfZone;
    }

    public function import(): ImportResult
    {
        $today = self::byZone($this->client->day(0));
        $tomorrow = self::byZone($this->client->day(1));

        if ($today === []) {
            throw SourceException::badResponse(ImportSource::NwsSurfZone, 'no surf zone rows');
        }

        $warnings = [];

        foreach ($today as $zone => $row) {
            $issuedOn = self::issuedOn($row);

            if ($issuedOn === null) {
                $warnings[] = "{$zone}: no issue date";

                continue;
            }

            $days = [SurfZoneDay::fromNws($row)];

            if (isset($tomorrow[$zone])) {
                $days[] = SurfZoneDay::fromNws($tomorrow[$zone]);
            }

            $this->readings->put(ConditionsKind::SurfZone, $zone, (new SurfZoneForecast($zone, $issuedOn, $days))->toArray());
        }

        return new ImportResult(updated: count($today) - count($warnings), warnings: $warnings);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private static function byZone(array $rows): array
    {
        $zones = [];

        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? $row['id'] : '';

            if (preg_match(self::ZONE_PATTERN, $id) === 1) {
                $zones[strtoupper($id)] = $row;
            }
        }

        return $zones;
    }

    /**
     * `productdat` ("12/21/2026"), a date on the coast.
     *
     * @param  array<string, mixed>  $row
     */
    private static function issuedOn(array $row): ?CarbonImmutable
    {
        $date = is_string($row['productdat'] ?? null) ? CarbonImmutable::createFromFormat('!m/d/Y', trim($row['productdat'])) : null;

        return $date instanceof CarbonImmutable ? $date : null;
    }
}
