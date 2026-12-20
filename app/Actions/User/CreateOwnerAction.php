<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the owner account, or promotes the user who already has the email
 * (setting a new password; the name is kept).
 */
final class CreateOwnerAction
{
    public const int MIN_PASSWORD_LENGTH = 12;

    public function __construct(private readonly UserRepository $users) {}

    public function execute(string $email, string $name, string $password): User
    {
        Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:'.self::MIN_PASSWORD_LENGTH],
            ],
        )->validate();

        $existing = $this->users->findByEmail($email);

        if ($existing !== null) {
            return $this->users->update($existing, ['password' => $password, 'is_owner' => true]);
        }

        return $this->users->create([
            'email' => $email,
            'name' => $name,
            'password' => $password,
            'is_owner' => true,
        ]);
    }
}
