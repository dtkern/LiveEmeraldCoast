<?php

declare(strict_types=1);

namespace App\Services\Sources\Epa;

use App\Contracts\Importer;
use App\Data\Conditions\UvForecast;
use App\Data\ImportResult;
use App\Enums\ConditionsKind;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Repositories\BeachRepository;
use App\Repositories\ConditionsReadingRepository;
use App\Services\Sources\PerStation;
use Carbon\CarbonImmutable;

/**
 * Today's UV index forecast for every ZIP code a visible beach reads from.
 */
final readonly class UvImporter implements Importer
{
    public function __construct(
        private EpaUvClient $epa,
        private BeachRepository $beaches,
        private ConditionsReadingRepository $readings,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::EpaUv;
    }

    public function import(): ImportResult
    {
        return PerStation::run(ImportSource::EpaUv, $this->beaches->visibleDistinct('uv_zip'), function (string $zip): void {
            $daily = $this->epa->daily($zip);
            $date = CarbonImmutable::createFromFormat('!M/d/Y', trim($daily['DATE']));

            if (! $date instanceof CarbonImmutable) {
                throw new SourceException("EPA date \"{$daily['DATE']}\" is not a date.");
            }

            $this->readings->put(ConditionsKind::Uv, $zip, (new UvForecast($zip, (int) $daily['UV_INDEX'], $date))->toArray());
        }, 'No UV index for');
    }
}
