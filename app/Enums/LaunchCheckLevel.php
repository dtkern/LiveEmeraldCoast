<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The outcome of one launch check: fine, worth a look, or blocking.
 */
enum LaunchCheckLevel: string
{
    case Pass = 'pass';
    case Warn = 'warn';
    case Fail = 'fail';

    public function icon(): string
    {
        return match ($this) {
            self::Pass => '✅',
            self::Warn => '⚠️',
            self::Fail => '❌',
        };
    }
}
