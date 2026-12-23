<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PlaceKind;

/**
 * One place as OpenStreetMap returned it, before PlaceSync places it in a
 * town and stores it.
 */
final readonly class PlaceData
{
    /**
     * @param  list<string>|null  $cuisine  labels, e.g. "Coffee Shop"
     */
    public function __construct(
        public string $osmType,
        public int $osmId,
        public PlaceKind $kind,
        public string $name,
        public ?array $cuisine,
        public ?string $brand,
        public ?string $address,
        public ?string $city,
        public ?string $phone,
        public ?string $website,
        public ?string $openingHours,
        public ?string $wikidata,
        public float $latitude,
        public float $longitude,
    ) {}

    public function key(): string
    {
        return "{$this->osmType}/{$this->osmId}";
    }
}
