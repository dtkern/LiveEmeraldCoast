<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;

/**
 * Brings one outside source's data into the site. Implementations are tagged
 * ImporterRegistry::TAG; RunImportAction records each run.
 */
interface Importer
{
    public function source(): ImportSource;

    /**
     * Fetches and stores the source's data.
     *
     * @throws SourceException when the source cannot be used at all
     */
    public function import(): ImportResult;
}
