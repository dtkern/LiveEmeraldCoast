<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PageKind;
use App\Enums\PublishStatus;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Page>
 */
final class PageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => PageKind::Custom,
            'slug' => fake()->unique()->slug(3),
            'title' => fake()->sentence(3),
            'sections' => [],
            'status' => PublishStatus::Draft,
            'show_in_nav' => false,
            'nav_position' => 0,
            'noindex' => false,
        ];
    }

    public function home(): static
    {
        return $this->state(fn (array $attributes): array => ['kind' => PageKind::Home, 'slug' => '', 'title' => 'Home']);
    }

    public function custom(string $slug): static
    {
        return $this->state(fn (array $attributes): array => ['kind' => PageKind::Custom, 'slug' => $slug]);
    }

    public function intro(Model $subject): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => PageKind::Intro,
            'slug' => null,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => PublishStatus::Draft, 'published_at' => null]);
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => PublishStatus::Published, 'published_at' => now()->subHour()]);
    }

    public function withRichText(string $html): static
    {
        return $this->state(fn (array $attributes): array => [
            'sections' => [['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => $html, 'anchor' => null]]],
        ]);
    }
}
