<?php

declare(strict_types=1);

namespace App\Actions\Place;

use App\Actions\Setting\SaveSettingsAction;
use App\Enums\PlaceKind;
use App\Enums\ReviewStatus;
use App\Models\User;
use App\Repositories\PlaceClaimRepository;
use App\Repositories\PlaceReportRepository;
use App\Repositories\PlaceRepository;
use App\Repositories\TownRepository;

/**
 * The browser suite's places in Destin, reset on every run: a restaurant,
 * a hotel and a museum, none managed, reported or locked; the member's
 * claim on the hotel waiting for the owner; and the Booking.com pattern
 * switched on. Only `lec:browser:seed` runs it.
 */
final readonly class SeedBrowserPlacesAction
{
    public const string BOOKING_PATTERN = 'https://www.booking.com/searchresults.html?ss={query}&aid=e2e';

    /** @var list<array{0: string, 1: string, 2: PlaceKind, 3: array<string, string>}> slug, name, kind, details */
    private const array PLACES = [
        ['e2e-harbor-grill-destin', 'E2E Harbor Grill', PlaceKind::Restaurant, ['address' => '1 Harbor Blvd', 'opening_hours' => 'Mo-Su 11:00-21:00', 'phone' => '(850) 555-0101']],
        ['e2e-gulf-hotel-destin', 'E2E Gulf Hotel', PlaceKind::Hotel, ['address' => '2 Gulf Shore Dr', 'phone' => '(850) 555-0102']],
        ['e2e-fishing-museum-destin', 'E2E Fishing Museum', PlaceKind::Museum, ['address' => '3 Stahlman Ave', 'opening_hours' => 'Tu-Sa 09:00-16:30']],
        // A second kind to eat, so Eat shows its kind chips without imported places.
        ['e2e-morning-cup-destin', 'E2E Morning Cup', PlaceKind::Cafe, ['address' => '4 Harbor Blvd', 'opening_hours' => 'Mo-Su 06:30-14:00']],
    ];

    public function __construct(
        private PlaceRepository $places,
        private PlaceClaimRepository $claims,
        private PlaceReportRepository $reports,
        private TownRepository $towns,
        private SaveSettingsAction $saveSettings,
    ) {}

    public function execute(User $member): void
    {
        $destin = $this->towns->findBySlug('destin');

        if ($destin === null) {
            return;
        }

        foreach (self::PLACES as $index => [$slug, $name, $kind, $details]) {
            $attributes = [
                'name' => $name,
                'kind' => $kind,
                'category' => $kind->category(),
                'cuisine' => $kind === PlaceKind::Restaurant ? ['Seafood'] : null,
                'address' => null, 'phone' => null, 'website' => null, 'opening_hours' => null, 'description' => null,
                ...$details,
                'town_id' => $destin->id,
                'latitude' => (float) $destin->latitude + 0.002 * ($index + 1),
                'longitude' => (float) $destin->longitude,
                'is_visible' => true,
                'missing_since' => null,
                'hidden_by_reports_at' => null,
                'claimed_by_id' => null,
                'main_media_id' => null,
                'locked_fields' => null,
            ];
            $place = $this->places->findBySlug($slug);
            $place = $place === null ? $this->places->create([...$attributes, 'slug' => $slug]) : $this->places->update($place, $attributes);

            $this->claims->deleteForPlace($place);
            $this->reports->deleteForPlace($place);

            if ($kind === PlaceKind::Hotel) {
                $this->claims->create(['place_id' => $place->id, 'user_id' => $member->id, 'role' => 'Front desk manager', 'contact' => '(850) 555-0102', 'status' => ReviewStatus::Pending]);
            }
        }

        $this->saveSettings->execute(['affiliates.booking.pattern' => self::BOOKING_PATTERN, 'affiliates.booking.on' => true]);
    }
}
