<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonInterface;

/**
 * One `<url>` of the sitemap: an absolute address and when it last changed.
 */
final readonly class SitemapEntry
{
    public function __construct(
        public string $url,
        public ?CarbonInterface $lastModified,
    ) {}
}
