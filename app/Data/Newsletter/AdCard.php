<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

/**
 * An own ad as an email sponsored card, always labeled "Sponsored".
 */
final readonly class AdCard
{
    public function __construct(
        public int $houseAdId,
        public string $headline,
        public string $body,
        public string $buttonLabel,
        public string $url,
        public ?string $imageUrl,
    ) {}
}
