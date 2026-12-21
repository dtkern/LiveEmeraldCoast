<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Models\BeachAccessPoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An owner point with nothing known about its amenities, unless a state
 * says otherwise.
 *
 * @extends Factory<BeachAccessPoint>
 */
final class BeachAccessPointFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source' => AccessPointSource::Owner,
            'external_id' => null,
            'beach_id' => null,
            'name' => fake()->streetName().' beach access',
            'county' => County::Okaloosa,
            'latitude' => fake()->randomFloat(7, 30.0, 30.6),
            'longitude' => fake()->randomFloat(7, -87.4, -85.4),
            'is_visible' => true,
        ];
    }

    public function fdep(string $externalId): static
    {
        return $this->state(fn (array $attributes): array => ['source' => AccessPointSource::Fdep, 'external_id' => $externalId]);
    }

    public function walton(string $externalId): static
    {
        return $this->state(fn (array $attributes): array => ['source' => AccessPointSource::Walton, 'external_id' => $externalId, 'county' => County::Walton]);
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes): array => ['source' => AccessPointSource::Owner, 'external_id' => null]);
    }

    public function missing(): static
    {
        return $this->state(fn (array $attributes): array => ['missing_since' => now()->subDay()]);
    }

    /**
     * @param  list<string>  $fields
     */
    public function locked(array $fields): static
    {
        return $this->state(fn (array $attributes): array => ['locked_fields' => $fields]);
    }
}
