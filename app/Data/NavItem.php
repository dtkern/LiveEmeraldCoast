<?php

declare(strict_types=1);

namespace App\Data;

/**
 * One link of the site menu or the mobile tabs.
 */
final readonly class NavItem
{
    public function __construct(
        public string $label,
        public string $url,
        public bool $isCurrent,
    ) {}
}
