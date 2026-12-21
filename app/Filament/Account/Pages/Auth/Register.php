<?php

declare(strict_types=1);

namespace App\Filament\Account\Pages\Auth;

use App\Actions\User\RegisterMemberAction;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/**
 * Member sign-up: Filament's own page, with the name asked for as the
 * display name and the account opened through RegisterMemberAction.
 */
final class Register extends BaseRegister
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        return app(RegisterMemberAction::class)->execute(
            (string) $data['name'],
            (string) $data['email'],
            (string) $data['password'],
        );
    }

    protected function getNameFormComponent(): Component
    {
        return DisplayName::field();
    }
}
