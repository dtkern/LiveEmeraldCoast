<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * The conditions near one town at one moment.
 */
final readonly class ConditionsSnapshot
{
    /**
     * @param  list<ConditionsItem>  $items
     */
    public function __construct(
        public string $townName,
        public array $items,
        public CarbonImmutable $updatedAt,
    ) {}
}
