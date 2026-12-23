<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a newsletter subscriber stands: waiting for the confirmation by
 * email, subscribed, or unsubscribed.
 */
enum SubscriberStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Unsubscribed = 'unsubscribed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for confirmation',
            self::Confirmed => 'Subscribed',
            self::Unsubscribed => 'Unsubscribed',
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
