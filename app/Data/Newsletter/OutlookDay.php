<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

use App\Enums\RipCurrentRisk;

/**
 * One weekend day of the newsletter's beach and weather outlook: the
 * daytime forecast, and the rip current risk when the surf zone forecast
 * reaches that day.
 */
final readonly class OutlookDay
{
    public function __construct(
        public string $label,
        public ?int $highF,
        public ?string $shortForecast,
        public ?RipCurrentRisk $rip,
    ) {}
}
