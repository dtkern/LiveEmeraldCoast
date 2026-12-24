<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

/**
 * A "Places to try" card: a picture card with the place's own photo, else a
 * text card (never a stock picture).
 */
final readonly class PlaceCard
{
    public function __construct(
        public int $id,
        public string $name,
        public string $kindLabel,
        public string $townName,
        public string $url,
        public ?string $imageUrl,
    ) {}
}
