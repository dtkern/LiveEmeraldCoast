<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\NewsletterClick;
use App\Models\NewsletterDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsletterClick>
 */
final class NewsletterClickFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'newsletter_delivery_id' => NewsletterDelivery::factory(),
            'link_key' => 'see-all',
            'url' => 'https://liveemeraldcoast.com/events',
            'house_ad_id' => null,
            'clicked_at' => now(),
        ];
    }
}
