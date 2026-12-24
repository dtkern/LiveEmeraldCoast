<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a newsletter subscriber stands: waiting for the confirmation by
 * email, subscribed, unsubscribed, or suppressed (SES reported the address
 * as dead or as complaining; see SuppressionReason).
 */
enum SubscriberStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Unsubscribed = 'unsubscribed';
    case Suppressed = 'suppressed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for confirmation',
            self::Confirmed => 'Subscribed',
            self::Unsubscribed => 'Unsubscribed',
            self::Suppressed => 'Suppressed',
        };
    }

    /**
     * @return array<string, string> value => label
     */
    public static function options(): array
    {
        return array_column(array_map(fn (self $status): array => [$status->value, $status->label()], self::cases()), 1, 0);
    }
}
