<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Enums\EventStatus;
use App\Enums\PlaceKind;
use App\Models\Activity;
use App\Models\Beach;
use App\Models\Event;
use App\Models\Place;
use App\Models\Post;
use App\Services\Settings\Settings;
use App\Support\EventTimes;
use App\Support\SafeLink;
use Carbon\CarbonImmutable;

/**
 * Structured data (schema.org) blocks of public pages.
 */
final readonly class JsonLdBuilder
{
    private const array SOCIAL_KEYS = ['facebook', 'instagram', 'x', 'tiktok', 'youtube', 'pinterest', 'linkedin'];

    public function __construct(private Settings $settings) {}

    /**
     * The home page: the site and the organization behind it, with its social profiles.
     *
     * @return array<string, mixed>
     */
    public function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $this->siteName(),
            'url' => self::siteUrl().'/',
            'publisher' => $this->organization(),
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $items): array
    {
        $elements = [];

        foreach ($items as $index => $item) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * A beach: where it is and the town it is in.
     *
     * @return array<string, mixed>
     */
    public function beach(Beach $beach, string $url): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Beach',
            'name' => $beach->name,
            'url' => $url,
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $beach->latitude,
                'longitude' => (float) $beach->longitude,
            ],
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => $beach->town->name,
                'addressRegion' => 'FL',
                'addressCountry' => 'US',
            ],
        ];
    }

    /**
     * An event at a place: its times in the coast's time with their offset
     * (the date alone when it lasts all day), with no end when the end is
     * only an estimate.
     *
     * @return array<string, mixed>
     */
    public function event(Event $event, string $url, ?string $imageUrl): array
    {
        $at = fn (CarbonImmutable $time): string => $event->is_all_day
            ? $time->setTimezone(EventTimes::zone())->format('Y-m-d')
            : $time->setTimezone(EventTimes::zone())->toIso8601String();
        $venue = is_string($event->venue_name) && trim($event->venue_name) !== '' ? trim($event->venue_name) : null;
        $address = is_string($event->address) && trim($event->address) !== '' ? trim($event->address) : null;
        $description = is_string($event->description) && trim($event->description) !== '' ? SeoMetaBuilder::excerpt($event->description) : null;

        return [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $event->title,
            'url' => $url,
            ...($imageUrl === null ? [] : ['image' => $imageUrl]),
            ...($description === null ? [] : ['description' => $description]),
            'startDate' => $at($event->starts_at),
            ...($event->end_is_estimated ? [] : ['endDate' => $at($event->ends_at)]),
            'eventStatus' => match ($event->status) {
                EventStatus::Scheduled => 'https://schema.org/EventScheduled',
                EventStatus::Canceled => 'https://schema.org/EventCancelled',
                EventStatus::Postponed => 'https://schema.org/EventPostponed',
            },
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => [
                '@type' => 'Place',
                'name' => $venue ?? $event->town->name,
                'address' => [
                    '@type' => 'PostalAddress',
                    ...($address === null ? [] : ['streetAddress' => $address]),
                    'addressLocality' => $event->town->name,
                    'addressRegion' => 'FL',
                    'addressCountry' => 'US',
                ],
                'geo' => [
                    '@type' => 'GeoCoordinates',
                    'latitude' => (float) $event->latitude,
                    'longitude' => (float) $event->longitude,
                ],
            ],
        ];
    }

    /**
     * A place as its schema.org business type, with its address, position,
     * phone, own website, cuisines and picture.
     *
     * @return array<string, mixed>
     */
    public function place(Place $place, string $url, ?string $imageUrl): array
    {
        $address = is_string($place->address) && trim($place->address) !== '' ? trim($place->address) : null;
        $phone = is_string($place->phone) && trim($place->phone) !== '' ? trim($place->phone) : null;
        $website = SafeLink::web($place->website);

        return [
            '@context' => 'https://schema.org',
            '@type' => self::placeType($place->kind),
            '@id' => $url,
            'name' => $place->name,
            ...($imageUrl === null ? [] : ['image' => $imageUrl]),
            'address' => [
                '@type' => 'PostalAddress',
                ...($address === null ? [] : ['streetAddress' => $address]),
                'addressLocality' => $place->town->name,
                'addressRegion' => 'FL',
                'addressCountry' => 'US',
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $place->latitude,
                'longitude' => (float) $place->longitude,
            ],
            ...($phone === null ? [] : ['telephone' => $phone]),
            ...($website === null ? [] : ['url' => $website]),
            ...($place->cuisine === null || $place->cuisine === [] ? [] : ['servesCuisine' => $place->cuisine]),
        ];
    }

    /**
     * An activity as a TouristTrip, with its offer (the partner's booking
     * page) and its rating when it has reviews.
     *
     * @return array<string, mixed>
     */
    public function activity(Activity $activity, string $url): array
    {
        $summary = is_string($activity->summary) && trim($activity->summary) !== '' ? SeoMetaBuilder::excerpt($activity->summary) : null;
        $image = SafeLink::web($activity->image_url);
        $booking = SafeLink::web($activity->booking_url);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'TouristTrip',
            '@id' => $url,
            'name' => $activity->title,
            ...($summary === null ? [] : ['description' => $summary]),
            ...($image === null ? [] : ['image' => $image]),
            ...($activity->price_from === null || $booking === null ? [] : ['offers' => [
                '@type' => 'Offer',
                'price' => $activity->price_from,
                'priceCurrency' => $activity->currency,
                'url' => $booking,
            ]]),
            ...($activity->rating === null || $activity->review_count === 0 ? [] : ['aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => $activity->rating,
                'reviewCount' => $activity->review_count,
                'bestRating' => 5,
            ]]),
        ];
    }

    public static function placeType(PlaceKind $kind): string
    {
        return match ($kind) {
            PlaceKind::Restaurant => 'Restaurant',
            PlaceKind::FastFood => 'FastFoodRestaurant',
            PlaceKind::Cafe => 'CafeOrCoffeeShop',
            PlaceKind::Bar => 'BarOrPub',
            PlaceKind::IceCream => 'IceCreamShop',
            PlaceKind::Hotel => 'Hotel',
            PlaceKind::Motel => 'Motel',
            PlaceKind::GuestHouse => 'LodgingBusiness',
            PlaceKind::Campground, PlaceKind::RvPark => 'Campground',
            PlaceKind::Museum, PlaceKind::Gallery => 'Museum',
            PlaceKind::ThemePark, PlaceKind::WaterPark => 'AmusementPark',
            PlaceKind::Aquarium => 'Aquarium',
            PlaceKind::Zoo => 'Zoo',
            PlaceKind::GolfCourse, PlaceKind::MiniGolf => 'GolfCourse',
            PlaceKind::Marina => 'Marina',
            PlaceKind::Attraction, PlaceKind::Viewpoint, PlaceKind::Arcade => 'TouristAttraction',
        };
    }

    /**
     * A blog post, written and published by the site's organization.
     *
     * @return array<string, mixed>
     */
    public function blogPosting(Post $post, string $url, ?string $imageUrl): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'mainEntityOfPage' => $url,
            ...($post->published_at === null ? [] : ['datePublished' => $post->published_at->toIso8601String()]),
            ...($post->updated_at === null ? [] : ['dateModified' => $post->updated_at->toIso8601String()]),
            ...($imageUrl === null ? [] : ['image' => $imageUrl]),
            'author' => $this->organization(),
            'publisher' => $this->organization(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function organization(): array
    {
        $sameAs = [];

        foreach (self::SOCIAL_KEYS as $key) {
            $url = $this->settings->get("social.{$key}");

            if (is_string($url) && $url !== '') {
                $sameAs[] = $url;
            }
        }

        return [
            '@type' => 'Organization',
            'name' => $this->siteName(),
            'url' => self::siteUrl().'/',
            ...($sameAs === [] ? [] : ['sameAs' => $sameAs]),
        ];
    }

    public static function siteUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    private function siteName(): string
    {
        return (string) $this->settings->get('site.name');
    }
}
