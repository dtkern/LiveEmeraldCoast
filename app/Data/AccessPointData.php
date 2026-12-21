<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Models\BeachAccessPoint;

/**
 * One access point as a source describes it. `null` amenities are unknown.
 */
final readonly class AccessPointData
{
    public function __construct(
        public string $externalId,
        public string $name,
        public ?string $areaName,
        public ?string $accessNumber,
        public ?bool $isRegional,
        public ?string $address,
        public County $county,
        public float $latitude,
        public float $longitude,
        public ?bool $hasParking,
        public ?int $parkingSpaces,
        public ?bool $parkingFee,
        public ?bool $hasRestrooms,
        public ?bool $hasShowers,
        public ?bool $hasWalkover,
        public ?bool $isAda,
        public ?bool $hasLifeguard,
        public ?bool $allowsDogs,
    ) {}

    public function withExternalId(string $externalId): self
    {
        return new self(
            $externalId, $this->name, $this->areaName, $this->accessNumber, $this->isRegional, $this->address, $this->county,
            $this->latitude, $this->longitude, $this->hasParking, $this->parkingSpaces, $this->parkingFee, $this->hasRestrooms,
            $this->hasShowers, $this->hasWalkover, $this->isAda, $this->hasLifeguard, $this->allowsDogs,
        );
    }

    /**
     * The columns the source fills, without `source` and `external_id`.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'name' => mb_substr($this->name, 0, 160),
            'area_name' => $this->areaName === null ? null : mb_substr($this->areaName, 0, 160),
            'access_number' => $this->accessNumber === null ? null : mb_substr($this->accessNumber, 0, 16),
            'is_regional' => $this->isRegional,
            'address' => $this->address === null ? null : mb_substr($this->address, 0, 255),
            'county' => $this->county,
            'latitude' => round($this->latitude, 7),
            'longitude' => round($this->longitude, 7),
            'has_parking' => $this->hasParking,
            'parking_spaces' => $this->parkingSpaces,
            'parking_fee' => $this->parkingFee,
            'has_restrooms' => $this->hasRestrooms,
            'has_showers' => $this->hasShowers,
            'has_walkover' => $this->hasWalkover,
            'is_ada' => $this->isAda,
            'has_lifeguard' => $this->hasLifeguard,
            'allows_dogs' => $this->allowsDogs,
        ];
    }

    /**
     * An unsaved point of the source, shown on the site.
     */
    public function toModel(AccessPointSource $source): BeachAccessPoint
    {
        return new BeachAccessPoint($this->attributes() + ['source' => $source, 'external_id' => $this->externalId, 'is_visible' => true]);
    }
}
