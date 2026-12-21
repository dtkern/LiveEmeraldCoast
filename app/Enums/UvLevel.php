<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The EPA UV index scale.
 */
enum UvLevel: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';
    case VeryHigh = 'very_high';
    case Extreme = 'extreme';

    public static function fromIndex(int $index): self
    {
        return match (true) {
            $index <= 2 => self::Low,
            $index <= 5 => self::Moderate,
            $index <= 7 => self::High,
            $index <= 10 => self::VeryHigh,
            default => self::Extreme,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Moderate => 'Moderate',
            self::High => 'High',
            self::VeryHigh => 'Very high',
            self::Extreme => 'Extreme',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Low => 'good',
            self::Moderate => 'neutral',
            self::High => 'caution',
            self::VeryHigh, self::Extreme => 'danger',
        };
    }
}
