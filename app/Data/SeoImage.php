<?php

declare(strict_types=1);

namespace App\Data;

/**
 * The share image of a page (og:image). Its size is null for a source's
 * picture linked by address, whose size is not known.
 */
final readonly class SeoImage
{
    public function __construct(
        public string $url,
        public ?int $width,
        public ?int $height,
        public ?string $alt,
    ) {}
}
