<?php

declare(strict_types=1);

namespace App\Data\Conditions;

/**
 * The active alerts of one forecast zone. An empty list is a fresh "no
 * alerts", not a missing reading.
 */
final readonly class WeatherAlerts
{
    /**
     * @param  list<WeatherAlert>  $alerts
     */
    public function __construct(public array $alerts) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['alerts' => array_map(fn (WeatherAlert $alert): array => $alert->toArray(), $this->alerts)];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $alerts = is_array($data['alerts'] ?? null) ? $data['alerts'] : [];

        return new self(array_values(array_map(fn (array $alert): WeatherAlert => WeatherAlert::fromArray($alert), $alerts)));
    }
}
