<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Area;
use App\Models\NewsletterIssue;
use App\Models\NewsletterIssueArea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsletterIssueArea>
 */
final class NewsletterIssueAreaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'newsletter_issue_id' => NewsletterIssue::factory(),
            'area_id' => Area::factory(),
            'event_ids' => [],
            'place_ids' => [],
        ];
    }
}
