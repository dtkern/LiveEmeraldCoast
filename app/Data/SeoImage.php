<?php

declare(strict_types=1);

namespace App\Data;

/**
 * The share image of a page (og:image).
 */
final readonly class SeoImage
{
    public function __construct(
        public string $url,
        public int $width,
        public int $height,
        public ?string $alt,
    ) {}
}
