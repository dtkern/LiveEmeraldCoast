<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use App\Enums\RedTideLevel;
use Carbon\CarbonImmutable;

/**
 * The worst recent FWC red tide sample near a beach.
 */
final readonly class RedTideSummary
{
    public function __construct(
        public RedTideLevel $level,
        public CarbonImmutable $sampledOn,
        public string $location,
    ) {}
}
