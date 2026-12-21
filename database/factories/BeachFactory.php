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

    /**
     * Linked to its conditions sources, as the imports and the seeder leave it.
     */
    public function linked(string $zone = 'FLZ206', string $grid = 'MOB/111,57', ?string $tide = '8729547', ?string $water = '8729210', ?string $uv = '32541'): static
    {
        [$office, $cell] = explode('/', $grid);
        [$x, $y] = array_map(intval(...), explode(',', $cell));

        return $this->state(fn (array $attributes): array => [
            'nws_office' => $office,
            'nws_grid_x' => $x,
            'nws_grid_y' => $y,
            'nws_zone' => $zone,
            'nws_station' => 'KDTS',
            'nws_linked_at' => now(),
            'tide_station' => $tide,
            'water_temp_station' => $water,
            'uv_zip' => $uv,
        ]);
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes): array => ['is_visible' => false]);
    }
}
