<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a week's newsletter issue stands: opened (notes may be written),
 * built (its picks are chosen), paused by the owner, being sent, sent,
 * stopped part way by the owner, or skipped (not sent that week).
 */
enum IssueStatus: string
{
    case Draft = 'draft';
    case Built = 'built';
    case Paused = 'paused';
    case Sending = 'sending';
    case Sent = 'sent';
    case Stopped = 'stopped';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Built => 'Ready',
            self::Paused => 'Paused',
            self::Sending => 'Sending',
            self::Sent => 'Sent',
            self::Stopped => 'Stopped',
            self::Skipped => 'Skipped',
        };
    }

    /**
     * Whether the issue has started going out or is over: no more building or editing.
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::Sending, self::Sent, self::Stopped, self::Skipped], true);
    }

    /**
     * @return array<string, string> value => label
     */
    public static function options(): array
    {
        return array_column(array_map(fn (self $status): array => [$status->value, $status->label()], self::cases()), 1, 0);
    }
}
