<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;

/**
 * One period of the NWS forecast ("Today", "Tonight", …).
 */
final readonly class ForecastPeriod
{
    public function __construct(
        public string $name,
        public int $temperatureF,
        public string $shortForecast,
        public bool $isDaytime,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'temperature_f' => $this->temperatureF,
            'short_forecast' => $this->shortForecast,
            'is_daytime' => $this->isDaytime,
            'starts_at' => DateField::write($this->startsAt),
            'ends_at' => DateField::write($this->endsAt),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) $data['name'],
            temperatureF: (int) $data['temperature_f'],
            shortForecast: (string) $data['short_forecast'],
            isDaytime: (bool) $data['is_daytime'],
            startsAt: DateField::read($data['starts_at']) ?? CarbonImmutable::now(),
            endsAt: DateField::read($data['ends_at']) ?? CarbonImmutable::now(),
        );
    }
}
