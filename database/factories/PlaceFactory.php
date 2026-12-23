<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PlaceKind;
use App\Models\Place;
use App\Models\Town;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A visible OpenStreetMap restaurant in a factory town.
 *
 * @extends Factory<Place>
 */
final class PlaceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'kind' => PlaceKind::Restaurant,
            'category' => PlaceKind::Restaurant->category(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 999999),
            'osm_type' => 'node',
            'osm_id' => fake()->unique()->numberBetween(1, 2_000_000_000),
            'town_id' => Town::factory(),
            'latitude' => fake()->randomFloat(7, 30.0, 30.6),
            'longitude' => fake()->randomFloat(7, -87.4, -85.4),
            'is_visible' => true,
        ];
    }

    public function kind(PlaceKind $kind): static
    {
        return $this->state(fn (array $attributes): array => ['kind' => $kind, 'category' => $kind->category()]);
    }

    public function stay(): static
    {
        return $this->kind(PlaceKind::Hotel);
    }

    public function attraction(): static
    {
        return $this->kind(PlaceKind::Attraction);
    }

    /** Added by the owner: no OpenStreetMap id. */
    public function ownerMade(): static
    {
        return $this->state(fn (array $attributes): array => ['osm_type' => null, 'osm_id' => null]);
    }
}
