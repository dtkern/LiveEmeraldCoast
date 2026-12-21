<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RedTideLevel;
use App\Models\RedTideSample;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RedTideSample>
 */
final class RedTideSampleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hab_id' => 'HAB'.fake()->unique()->numerify('######-###'),
            'sampled_on' => now()->subDays(2)->toDateString(),
            'location' => fake()->streetName().' (Gulf)',
            'county' => 'Okaloosa',
            'latitude' => fake()->randomFloat(7, 30.2, 30.4),
            'longitude' => fake()->randomFloat(7, -87.4, -85.4),
            'level' => RedTideLevel::NotPresent,
        ];
    }
}
