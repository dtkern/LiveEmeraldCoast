<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a picture came from; anything but the owner's own uploads shows its
 * credit line when one is set.
 */
enum MediaSource: string
{
    case OwnerUpload = 'owner_upload';
    case Provider = 'provider';
    case Wikimedia = 'wikimedia';
    case Stock = 'stock';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::OwnerUpload => 'Owner upload',
            self::Provider => 'Provider',
            self::Wikimedia => 'Wikimedia Commons',
            self::Stock => 'Stock photo',
            self::Member => 'Member',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
