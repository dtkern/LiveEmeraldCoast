<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\Place;
use App\Models\PlaceClaim;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaceClaim>
 */
final class PlaceClaimFactory extends Factory
{
    protected $model = PlaceClaim::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'place_id' => Place::factory(),
            'user_id' => User::factory(),
            'role' => 'Owner',
            'contact' => fake()->numerify('(850) 555-####'),
            'status' => ReviewStatus::Pending,
        ];
    }
}
