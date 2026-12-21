<?php

declare(strict_types=1);

namespace App\Data\Conditions;

/**
 * Who posts the beach warning flags in a county, where they publish them
 * and how to get them by text. Linked, never fetched.
 */
final readonly class FlagInfo
{
    public function __construct(
        public string $agency,
        public ?string $url,
        public ?string $textAlert,
    ) {}
}
