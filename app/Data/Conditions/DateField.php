<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * How the conditions DTOs store a moment: an ISO-8601 string in UTC.
 */
final class DateField
{
    public static function write(?CarbonInterface $date): ?string
    {
        return $date?->toImmutable()->utc()->toIso8601String();
    }

    public static function read(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->utc() : null;
    }
}
