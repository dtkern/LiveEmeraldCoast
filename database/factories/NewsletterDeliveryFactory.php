<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NewsletterDelivery>
 */
final class NewsletterDeliveryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'newsletter_issue_id' => fn (): int => NewsletterIssue::query()->value('id') ?? NewsletterIssue::factory()->create()->id,
            'subscriber_id' => fn (): int => Subscriber::factory()->confirmed()->create()->id,
            'token' => Str::random(32),
            'home_area_id' => fn (array $attributes): int => Subscriber::query()->findOrFail($attributes['subscriber_id'])->home_area_id,
            'extra_area_ids' => [],
            'status' => DeliveryStatus::Sent,
            'sent_at' => now(),
        ];
    }

    public function bounced(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => DeliveryStatus::Bounced, 'bounced_at' => now()]);
    }
}
