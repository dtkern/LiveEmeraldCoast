<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

/**
 * "Your {area} extras": an extra area's note and its sponsored card.
 */
final readonly class ExtraBlock
{
    public function __construct(
        public int $areaId,
        public string $areaName,
        public ?string $noteHtml,
        public ?string $noteImageUrl,
        public ?AdCard $ad,
    ) {}
}
