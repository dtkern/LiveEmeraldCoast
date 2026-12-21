<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * FWC's red tide (Karenia brevis) abundance classes, in cells per liter.
 */
enum RedTideLevel: string
{
    case NotPresent = 'not_present';
    case VeryLow = 'very_low';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    /**
     * FWC's exact texts, e.g. "very low (>1,000-10,000)". Anything else is null.
     */
    public static function fromAbundance(string $text): ?self
    {
        $text = mb_strtolower(trim($text));

        return match (true) {
            str_starts_with($text, 'not present') => self::NotPresent,
            str_starts_with($text, 'very low (') => self::VeryLow,
            str_starts_with($text, 'low (') => self::Low,
            str_starts_with($text, 'medium (') => self::Medium,
            str_starts_with($text, 'high (') => self::High,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NotPresent => 'Not present',
            self::VeryLow => 'Very low',
            self::Low => 'Low',
            self::Medium => 'Medium',
            self::High => 'High',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::NotPresent => 'good',
            self::VeryLow, self::Low => 'caution',
            self::Medium, self::High => 'danger',
        };
    }

    /**
     * Higher is worse.
     */
    public function rank(): int
    {
        return match ($this) {
            self::NotPresent => 0,
            self::VeryLow => 1,
            self::Low => 2,
            self::Medium => 3,
            self::High => 4,
        };
    }
}
