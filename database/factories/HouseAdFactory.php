<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AdSlot;
use App\Models\HouseAd;
use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A running own ad for the home page feature, every area, with no dates.
 *
 * @extends Factory<HouseAd>
 */
final class HouseAdFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'headline' => mb_substr(fake()->sentence(4), 0, 60),
            'body' => mb_substr(fake()->sentence(10), 0, 140),
            'button_label' => 'Learn more',
            'url' => 'https://example.test/'.fake()->slug(2),
            'media_id' => Media::factory(),
            'slots' => [AdSlot::HomeFeature],
            'area_ids' => null,
            'categories' => null,
            'starts_on' => null,
            'ends_on' => null,
            'is_active' => true,
        ];
    }
}
