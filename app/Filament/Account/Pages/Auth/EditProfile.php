<?php

declare(strict_types=1);

namespace App\Filament\Account\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Component;

/**
 * The member's profile: display name, email and password, on Filament's
 * own page.
 */
final class EditProfile extends BaseEditProfile
{
    protected function getNameFormComponent(): Component
    {
        return DisplayName::field();
    }
}
