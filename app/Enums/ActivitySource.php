<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The booking partner an activity comes from.
 */
enum ActivitySource: string
{
    case Viator = 'viator';

    public function label(): string
    {
        return match ($this) {
            self::Viator => 'Viator',
        };
    }

    /**
     * The import that brings its activities; while it is switched off
     * (no key), its activities are not listed.
     */
    public function importSource(): ImportSource
    {
        return match ($this) {
            self::Viator => ImportSource::Viator,
        };
    }
}
