<?php

declare(strict_types=1);

namespace App\Filament\Account\Pages\Auth;

use Filament\Forms\Components\TextInput;

/**
 * The display name field shared by sign-up and the profile: it is the
 * credit line on everything the member shares.
 */
final class DisplayName
{
    public const int MAX_LENGTH = 60;

    public static function field(): TextInput
    {
        return TextInput::make('name')
            ->label('Display name')
            ->helperText('Shown with the events and photos you share.')
            ->required()
            ->maxLength(self::MAX_LENGTH)
            ->autofocus();
    }
}
