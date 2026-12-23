<?php

declare(strict_types=1);

namespace App\Support;

/**
 * "45 min", "2 h", "1 h 30 min".
 */
final class DurationLabel
{
    public static function of(?int $minutes): ?string
    {
        if ($minutes === null || $minutes <= 0) {
            return null;
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$rest} min",
            $rest === 0 => "{$hours} h",
            default => "{$hours} h {$rest} min",
        };
    }
}
