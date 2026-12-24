<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads and writes of users.
 */
final class UserRepository
{
    /**
     * Everyone who signed up as a member: the users who are not the owner.
     *
     * @return Builder<User>
     */
    public function membersQuery(): Builder
    {
        return User::query()->where('is_owner', false);
    }

    /**
     * The site's owner (the first, should there be several).
     */
    public function owner(): ?User
    {
        return User::query()->where('is_owner', true)->orderBy('id')->first();
    }

    public function ownerExists(): bool
    {
        return User::query()->where('is_owner', true)->exists();
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User
    {
        $user->forceFill($attributes)->save();

        return $user;
    }
}
