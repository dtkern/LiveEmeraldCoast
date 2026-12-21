<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Models\User;
use App\Repositories\UserRepository;
use SensitiveParameter;

/**
 * Opens a free member account: never the owner, never trusted. The
 * password may arrive plain or already hashed (Filament's sign-up form
 * hashes it); the model's `hashed` cast stores it hashed either way.
 */
final class RegisterMemberAction
{
    public function __construct(private readonly UserRepository $users) {}

    public function execute(string $name, string $email, #[SensitiveParameter] string $password): User
    {
        return $this->users->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_owner' => false,
            'is_trusted' => false,
        ]);
    }
}
