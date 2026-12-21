<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ImportSource;
use App\Models\ImportRun;
use Carbon\CarbonImmutable;

/**
 * The health of one source on the Data feeds screen.
 */
final readonly class SourceStatus
{
    public function __construct(
        public ImportSource $source,
        public ?ImportRun $lastRun,
        public ?CarbonImmutable $lastSuccessAt,
        public bool $isStale,
        public ?string $problem,
    ) {}
}
