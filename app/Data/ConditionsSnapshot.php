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

    /**
     * The sources of the items shown, once each.
     *
     * @return list<string>
     */
    public function credits(): array
    {
        return array_values(array_unique(array_filter(array_map(fn (ConditionsItem $item): string => $item->credit, $this->items))));
    }
}
