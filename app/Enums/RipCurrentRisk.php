<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The NWS rip current risk of a surf zone for a day.
 */
enum RipCurrentRisk: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';

    /**
     * "Low", "MODERATE", " high " → the risk; "N/A", empty or null → null.
     */
    public static function fromNws(?string $text): ?self
    {
        return $text === null ? null : self::tryFrom(mb_strtolower(trim($text)));
    }

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Moderate => 'Moderate',
            self::High => 'High',
        };
    }

    /**
     * How the conditions strip colors it.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Low => 'good',
            self::Moderate => 'caution',
            self::High => 'danger',
        };
    }
}
