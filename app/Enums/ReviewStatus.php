<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a member's event or photo stands in the owner's review queue.
 * Imported and owner content is approved from the start.
 */
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for review',
            self::Approved => 'Approved',
            self::Rejected => 'Not approved',
            self::Removed => 'Removed',
        };
    }
}
