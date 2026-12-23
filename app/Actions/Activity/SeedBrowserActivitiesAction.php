<?php

declare(strict_types=1);

namespace App\Actions\Activity;

use App\Enums\ActivityCategory;
use App\Enums\ActivitySource;
use App\Repositories\ActivityRepository;
use App\Repositories\TownRepository;

/**
 * The browser suite's two Viator activities in Destin, reset on every run.
 * Only `lec:browser:seed` runs it.
 */
final readonly class SeedBrowserActivitiesAction
{
    /** @var list<array{0: string, 1: string, 2: ActivityCategory, 3: float, 4: int, 5: int, 6: int}> external id, title, category, rating, reviews, price, minutes */
    private const array ACTIVITIES = [
        ['E2E-DOLPHIN', 'E2E Sunset Dolphin Cruise', ActivityCategory::Dolphins, 4.9, 812, 39, 90],
        ['E2E-FISHING', 'E2E Deep Sea Fishing', ActivityCategory::Fishing, 4.7, 233, 129, 240],
    ];

    public function __construct(
        private ActivityRepository $activities,
        private TownRepository $towns,
    ) {}

    public function execute(): void
    {
        $destin = $this->towns->findBySlug('destin');

        if ($destin === null) {
            return;
        }

        $existing = $this->activities->allOfSource(ActivitySource::Viator);

        foreach (self::ACTIVITIES as [$code, $title, $category, $rating, $reviews, $price, $minutes]) {
            $attributes = [
                'title' => $title,
                'category' => $category,
                'summary' => "{$title} from the Destin harbor. A seeded activity of the browser suite.",
                'rating' => $rating,
                'review_count' => $reviews,
                'price_from' => $price,
                'currency' => 'USD',
                'duration_minutes' => $minutes,
                'booking_url' => "https://www.viator.com/tours/Destin/e2e/d50001-{$code}?pid=P00000&mcid=42383&medium=api&campaign=e2e",
                'image_url' => null,
                'town_id' => $destin->id,
                'latitude' => $destin->latitude,
                'longitude' => $destin->longitude,
                'is_visible' => true,
                'missing_since' => null,
                'locked_fields' => null,
            ];
            $activity = $existing->get($code);

            if ($activity === null) {
                $this->activities->create([...$attributes, 'source' => ActivitySource::Viator, 'external_id' => $code, 'slug' => strtolower(str_replace(' ', '-', $title))]);
            } else {
                $this->activities->update($activity, $attributes);
            }
        }
    }
}
