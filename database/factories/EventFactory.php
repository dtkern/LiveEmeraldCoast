<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Enums\ReviewStatus;
use App\Models\Event;
use App\Models\Town;
use App\Models\User;
use App\Support\EventTimes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An approved event the owner added, in a factory town, starting tomorrow
 * at 7 PM coast time and ending 2 hours later.
 *
 * @extends Factory<Event>
 */
final class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->words(3, true));
        $startsAt = CarbonImmutable::now((string) config('lec.display_timezone'))->addDay()->setTime(19, 0)->utc();

        return [
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(8)),
            'title' => $title,
            'description' => fake()->sentence(12),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addHours(2),
            'end_is_estimated' => false,
            'is_all_day' => false,
            'time_tba' => false,
            'status' => EventStatus::Scheduled,
            'venue_name' => fake()->company(),
            'town_id' => Town::factory(),
            'latitude' => fake()->randomFloat(7, 30.2, 30.5),
            'longitude' => fake()->randomFloat(7, -87.2, -85.6),
            'review_status' => ReviewStatus::Approved,
            'is_visible' => true,
        ];
    }

    /**
     * A member's event waiting for review.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'review_status' => ReviewStatus::Pending,
            'submitted_by_id' => $attributes['submitted_by_id'] ?? User::factory(),
        ]);
    }

    public function imported(ImportSource $source): static
    {
        return $this->state(fn (array $attributes): array => [
            'import_source' => $source,
            'external_id' => (string) Str::uuid(),
        ]);
    }

    /**
     * An all-day event on the given coast date.
     */
    public function allDayOn(string $date): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_all_day' => true,
            ...EventTimes::allDay(CarbonImmutable::parse($date)),
        ]);
    }

    public function ofMember(User $member): static
    {
        return $this->state(fn (array $attributes): array => [
            'submitted_by_id' => $member->id,
        ]);
    }
}
