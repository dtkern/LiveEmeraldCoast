<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;

/**
 * The latest water temperature a NOAA station measured.
 */
final readonly class WaterTemperature
{
    public function __construct(
        public string $station,
        public string $stationName,
        public float $fahrenheit,
        public CarbonImmutable $observedAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'station' => $this->station,
            'station_name' => $this->stationName,
            'fahrenheit' => $this->fahrenheit,
            'observed_at' => DateField::write($this->observedAt),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            station: (string) ($data['station'] ?? ''),
            stationName: (string) ($data['station_name'] ?? ''),
            fahrenheit: (float) ($data['fahrenheit'] ?? 0),
            observedAt: DateField::read($data['observed_at'] ?? null) ?? CarbonImmutable::now(),
        );
    }
}
