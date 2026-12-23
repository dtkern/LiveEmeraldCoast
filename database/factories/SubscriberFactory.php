<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubscriberStatus;
use App\Models\Area;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A subscriber waiting for confirmation, mailed an hour ago.
 *
 * @extends Factory<Subscriber>
 */
final class SubscriberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => strtolower(fake()->unique()->safeEmail()),
            'home_area_id' => fn (): int => Area::query()->value('id') ?? Area::factory()->create()->id,
            'status' => SubscriberStatus::Pending,
            'confirmation_sent_at' => now()->subHour(),
            'source' => '/',
        ];
    }

    public function pending(): self
    {
        return $this->state(['status' => SubscriberStatus::Pending]);
    }

    public function confirmed(): self
    {
        return $this->state(['status' => SubscriberStatus::Confirmed, 'confirmed_at' => now()->subMinutes(30)]);
    }

    public function unsubscribed(): self
    {
        return $this->state(['status' => SubscriberStatus::Unsubscribed, 'confirmed_at' => now()->subDays(3), 'unsubscribed_at' => now()->subDay()]);
    }
}
