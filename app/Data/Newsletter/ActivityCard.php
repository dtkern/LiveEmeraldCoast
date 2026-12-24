<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

/**
 * The issue's "Things to do" card.
 */
final readonly class ActivityCard
{
    public function __construct(
        public int $id,
        public string $title,
        public string $url,
        public string $details,
        public string $townName,
        public ?string $imageUrl,
    ) {}
}
