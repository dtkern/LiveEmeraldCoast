<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a beach access point comes from: the state's statewide layer, Walton
 * County's own layer, or the owner.
 */
enum AccessPointSource: string
{
    case Fdep = 'fdep';
    case Walton = 'walton';
    case Owner = 'owner';

    public function label(): string
    {
        return match ($this) {
            self::Fdep => 'Florida DEP',
            self::Walton => 'Walton County',
            self::Owner => 'Added by you',
        };
    }

    /**
     * How the import of this source is named (on the Data feeds screen).
     */
    public function importLabel(): string
    {
        return match ($this) {
            self::Fdep => ImportSource::FdepAccess->label(),
            self::Walton => ImportSource::WaltonAccess->label(),
            self::Owner => $this->label(),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
