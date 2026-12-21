<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an import run stands.
 */
enum ImportRunStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Running',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Running => 'gray',
            self::Succeeded => 'success',
            self::Failed => 'danger',
        };
    }
}
