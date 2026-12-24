<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How one subscriber's copy of an issue went: handed to SES, delivered,
 * bounced for now (soft) or for good, marked as spam, or not sent because
 * the mailer refused it.
 */
enum DeliveryStatus: string
{
    case Sent = 'sent';
    case Delivered = 'delivered';
    case SoftBounced = 'soft_bounced';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent',
            self::Delivered => 'Delivered',
            self::SoftBounced => 'Soft bounce',
            self::Bounced => 'Bounced',
            self::Complained => 'Marked as spam',
            self::Failed => 'Failed',
        };
    }
}
