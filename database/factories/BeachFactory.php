<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\County;
use App\Models\Beach;
use App\Models\Town;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Beach>
 */
final class BeachFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->lastName().' Beach';

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'town_id' => Town::factory(),
            'county' => County::Okaloosa,
            'latitude' => fake()->randomFloat(7, 30.0, 30.6),
            'longitude' => fake()->randomFloat(7, -87.4, -85.4),
            'is_visible' => true,
            'assign_radius_miles' => 1.0,
            'assign_keywords' => null,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes): array => ['is_visible' => false]);
    }
}
