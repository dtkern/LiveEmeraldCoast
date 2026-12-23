<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Models\User;
use App\Repositories\UserRepository;

/**
 * Marks a member as trusted (their events and photos go live without
 * review) or takes the trust away.
 */
final class SetMemberTrustAction
{
    public function __construct(private readonly UserRepository $users) {}

    public function execute(User $member, bool $trusted): User
    {
        return $this->users->update($member, ['is_trusted' => $trusted]);
    }
}
