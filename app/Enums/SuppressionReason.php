<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why the newsletter stopped mailing an address: SES said it doesn't exist,
 * its reader marked an issue as spam, or it bounced three issues in a row.
 */
enum SuppressionReason: string
{
    case HardBounce = 'hard_bounce';
    case Complaint = 'complaint';
    case SoftBounces = 'soft_bounces';

    public function label(): string
    {
        return match ($this) {
            self::HardBounce => "Address doesn't exist",
            self::Complaint => 'Marked as spam',
            self::SoftBounces => 'Kept bouncing',
        };
    }
}
