<?php

declare(strict_types=1);

use App\Contracts\Importer;
use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Services\Sources\ImporterRegistry;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the framework through Tests\TestCase, which brings
| RefreshDatabase and the guard that keeps it on liveemeraldcoast_test.
| Unit tests stay framework-free.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * An importer for the source that returns the result or throws the
 * exception, bound as the only importer of the registry.
 */
function fakeImporter(ImportSource $source, ImportResult|Throwable $outcome): Importer
{
    $importer = new class($source, $outcome) implements Importer
    {
        public function __construct(
            private readonly ImportSource $source,
            private readonly ImportResult|Throwable $outcome,
        ) {}

        public function source(): ImportSource
        {
            return $this->source;
        }

        public function import(): ImportResult
        {
            if ($this->outcome instanceof Throwable) {
                throw $this->outcome;
            }

            return $this->outcome;
        }
    };

    app()->instance(ImporterRegistry::class, new ImporterRegistry([$importer]));

    return $importer;
}
