<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;

/**
 * The latest observation of a gridpoint's nearest station, with the
 * forecast period that has not ended yet. Any observed value may be
 * missing: stations drop sensors.
 */
final readonly class WeatherReading
{
    public function __construct(
        public ?int $temperatureF,
        public ?string $description,
        public ?int $windMph,
        public ?string $windDirection,
        public ?CarbonImmutable $observedAt,
        public ?ForecastPeriod $today,
        public string $station,
        /** @var list<ForecastPeriod> every forecast period that had not ended when read, at most 14 */
        public array $periods = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'temperature_f' => $this->temperatureF,
            'description' => $this->description,
            'wind_mph' => $this->windMph,
            'wind_direction' => $this->windDirection,
            'observed_at' => DateField::write($this->observedAt),
            'today' => $this->today?->toArray(),
            'station' => $this->station,
            'periods' => array_map(fn (ForecastPeriod $period): array => $period->toArray(), $this->periods),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            temperatureF: isset($data['temperature_f']) ? (int) $data['temperature_f'] : null,
            description: isset($data['description']) ? (string) $data['description'] : null,
            windMph: isset($data['wind_mph']) ? (int) $data['wind_mph'] : null,
            windDirection: isset($data['wind_direction']) ? (string) $data['wind_direction'] : null,
            observedAt: DateField::read($data['observed_at'] ?? null),
            today: is_array($data['today'] ?? null) ? ForecastPeriod::fromArray($data['today']) : null,
            station: (string) ($data['station'] ?? ''),
            periods: array_values(array_map(
                fn (array $period): ForecastPeriod => ForecastPeriod::fromArray($period),
                array_filter(is_array($data['periods'] ?? null) ? $data['periods'] : [], is_array(...)),
            )),
        );
    }
}
