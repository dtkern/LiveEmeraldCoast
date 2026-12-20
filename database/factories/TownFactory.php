<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\County;
use App\Models\Town;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Town>
 */
final class TownFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'county' => County::Okaloosa,
            'latitude' => fake()->randomFloat(7, 30.0, 30.6),
            'longitude' => fake()->randomFloat(7, -87.4, -85.4),
            'is_visible' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes): array => ['is_visible' => false]);
    }
}
