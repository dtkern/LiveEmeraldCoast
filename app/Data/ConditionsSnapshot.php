<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * The conditions at one place (a beach) at one moment, for the strip.
 */
final readonly class ConditionsSnapshot
{
    /**
     * @param  list<ConditionsItem>  $items
     */
    public function __construct(
        public string $placeName,
        public array $items,
        public CarbonImmutable $updatedAt,
    ) {}
}
