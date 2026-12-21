<?php

declare(strict_types=1);

namespace App\Services\Sources;

use App\Contracts\Importer;
use App\Enums\ImportSource;
use InvalidArgumentException;

/**
 * The importers, one per source, tagged TAG in AppServiceProvider.
 */
final class ImporterRegistry
{
    public const string TAG = 'lec.importers';

    /** @var array<string, Importer> */
    private array $importers = [];

    /**
     * @param  iterable<Importer>  $importers
     */
    public function __construct(iterable $importers)
    {
        foreach ($importers as $importer) {
            $this->importers[$importer->source()->value] = $importer;
        }
    }

    public function for(ImportSource $source): Importer
    {
        return $this->importers[$source->value] ?? throw new InvalidArgumentException("No importer for {$source->value}.");
    }
}
