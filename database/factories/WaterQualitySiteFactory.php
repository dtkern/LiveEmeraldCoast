<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\County;
use App\Models\WaterQualitySite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaterQualitySite>
 */
final class WaterQualitySiteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'station_id' => 'Oka'.fake()->unique()->numberBetween(100, 99999),
            'name' => fake()->streetName(),
            'county' => County::Okaloosa,
            'latitude' => fake()->randomFloat(7, 30.2, 30.4),
            'longitude' => fake()->randomFloat(7, -87.4, -85.4),
            'is_active' => true,
            'results_url' => 'https://www.floridahealth.gov/beach-detail/?County=Okaloosa',
            'missing_since' => null,
        ];
    }
}
