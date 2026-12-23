<?php

declare(strict_types=1);

namespace App\Data;

/**
 * One activity as a partner returned it, before ActivitySync stores it in
 * the town of the destination it was found in.
 */
final readonly class ActivityData
{
    public function __construct(
        public string $externalId,
        public string $title,
        public ?string $summary,
        public ?string $imageUrl,
        public ?float $rating,
        public int $reviewCount,
        public ?float $priceFrom,
        public string $currency,
        public ?int $durationMinutes,
        public string $bookingUrl,
        public string $townSlug,
    ) {}
}
