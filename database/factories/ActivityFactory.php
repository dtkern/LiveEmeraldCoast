<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ActivityCategory;
use App\Enums\ActivitySource;
use App\Models\Activity;
use App\Models\Town;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A visible Viator dolphin cruise in a factory town.
 *
 * @extends Factory<Activity>
 */
final class ActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = 'Dolphin Cruise '.fake()->unique()->numberBetween(1, 999999);
        $code = fake()->unique()->numerify('#####P#');

        return [
            'source' => ActivitySource::Viator,
            'external_id' => $code,
            'title' => $title,
            'slug' => Str::slug($title),
            'category' => ActivityCategory::Dolphins,
            'summary' => 'Watch dolphins play in the bay.',
            'rating' => 4.8,
            'review_count' => 120,
            'price_from' => 39,
            'currency' => 'USD',
            'duration_minutes' => 90,
            'booking_url' => "https://www.viator.com/tours/Destin/Dolphin-Cruise/d50001-{$code}",
            'town_id' => Town::factory(),
            'latitude' => fake()->randomFloat(7, 30.0, 30.6),
            'longitude' => fake()->randomFloat(7, -87.4, -85.4),
            'is_visible' => true,
        ];
    }
}
