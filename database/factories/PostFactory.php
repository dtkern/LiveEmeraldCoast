<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PublishStatus;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
final class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(3),
            'title' => rtrim(fake()->unique()->sentence(4), '.'),
            'excerpt' => fake()->sentence(12),
            'body_html' => '<p>'.fake()->paragraph().'</p>',
            'status' => PublishStatus::Draft,
            'published_at' => null,
            'noindex' => false,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => PublishStatus::Draft, 'published_at' => null]);
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => PublishStatus::Published, 'published_at' => now()->subHour()]);
    }

    public function inCategory(PostCategory $category): static
    {
        return $this->state(fn (array $attributes): array => ['post_category_id' => $category->id]);
    }

    public function sponsored(string $name): static
    {
        return $this->state(fn (array $attributes): array => ['sponsored_by' => $name]);
    }
}
