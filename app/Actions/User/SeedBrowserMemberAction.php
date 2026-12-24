<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Event\SubmitEventAction;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;

/**
 * The browser suite's member: a verified, untrusted member with this
 * address, name and password, created or reset, with a fresh daily event
 * limit. Only `lec:browser:seed` runs it.
 */
final readonly class SeedBrowserMemberAction
{
    public function __construct(
        private UserRepository $users,
        private RegisterMemberAction $register,
    ) {}

    public function execute(string $email, string $name, #[SensitiveParameter] string $password): User
    {
        $member = $this->users->findByEmail($email) ?? $this->register->execute($name, $email, $password);

        RateLimiter::clear(SubmitEventAction::LIMITER_PREFIX.$member->id);

        return $this->users->update($member, [
            'name' => $name,
            'password' => $password,
            'is_owner' => false,
            'is_trusted' => false,
            'email_verified_at' => $member->email_verified_at ?? now(),
        ]);
    }
}
