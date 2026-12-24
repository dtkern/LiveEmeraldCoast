<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsletterIssue>
 */
final class NewsletterIssueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sends_on' => '2027-01-07',
            'status' => IssueStatus::Draft,
        ];
    }

    public function built(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => IssueStatus::Built, 'built_at' => now()]);
    }
}
