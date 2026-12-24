<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\EventStatus;
use Carbon\CarbonImmutable;

/**
 * One event as a source returned it, before EventSync places and stores
 * it. Times are UTC. An all-day event carries coast midnight of its first
 * day in `startsAt`, and coast midnight of its last day (or null) in
 * `endsAt`.
 */
final readonly class EventData
{
    /**
     * @param  list<string>  $categories
     */
    public function __construct(
        public string $externalId,
        public string $title,
        public ?string $description,
        public CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public bool $isAllDay,
        public EventStatus $status = EventStatus::Scheduled,
        public ?string $venueName = null,
        public ?string $address = null,
        public ?string $city = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?string $url = null,
        public ?string $imageUrl = null,
        public ?string $priceText = null,
        public array $categories = [],
        public bool $timeTba = false,
    ) {}
}
