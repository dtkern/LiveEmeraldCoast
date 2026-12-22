<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MediaSource;
use App\Enums\ReviewStatus;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Media;
use App\Models\Town;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An approved member photo of a factory town, a member's picture credited
 * to them.
 *
 * @extends Factory<GalleryPhoto>
 */
final class GalleryPhotoFactory extends Factory
{
    protected $model = GalleryPhoto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_id' => Media::factory()->state(['source' => MediaSource::Member, 'credit' => fake()->name()]),
            'subject_type' => 'town',
            'subject_id' => Town::factory(),
            'user_id' => User::factory(),
            'caption' => fake()->sentence(4),
            'review_status' => ReviewStatus::Approved,
            'reviewed_at' => now(),
            'rights_confirmed_at' => now(),
        ];
    }

    public function onTown(string $slug): self
    {
        return $this->state(fn (): array => ['subject_type' => 'town', 'subject_id' => Town::where('slug', $slug)->value('id')]);
    }

    public function onBeach(string $slug): self
    {
        return $this->state(fn (): array => ['subject_type' => 'beach', 'subject_id' => Beach::where('slug', $slug)->value('id')]);
    }

    public function pending(): self
    {
        return $this->state(['review_status' => ReviewStatus::Pending, 'reviewed_at' => null]);
    }
}
