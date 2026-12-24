<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\LaunchCheckLevel;

/**
 * One line of `lec:launch:check`: what was checked, how it went, and what to do.
 */
final readonly class LaunchCheckResult
{
    public function __construct(
        public string $label,
        public LaunchCheckLevel $level,
        public ?string $detail = null,
    ) {}
}
