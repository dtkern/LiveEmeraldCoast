<?php

declare(strict_types=1);

namespace App\Actions\PlaceClaim;

use App\Enums\ReviewStatus;
use App\Models\Place;
use App\Models\PlaceClaim;
use App\Models\User;
use App\Repositories\PlaceClaimRepository;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A member asks to manage a place's page for its business, with their
 * role and a business phone or email the owner can check. One waiting
 * claim per member and place; a managed page takes no claims.
 */
final readonly class ClaimPlaceAction
{
    public const int ROLE_MAX = 120;

    public const int CONTACT_MAX = 160;

    public function __construct(private PlaceClaimRepository $claims) {}

    public function execute(User $member, Place $place, string $role, string $contact): PlaceClaim
    {
        $data = ['role' => trim($role), 'contact' => trim($contact)];
        Validator::make($data, [
            'role' => ['required', 'string', 'max:'.self::ROLE_MAX],
            'contact' => ['required', 'string', 'max:'.self::CONTACT_MAX],
        ])->validate();

        if ($place->claimed_by_id !== null) {
            throw ValidationException::withMessages(['role' => 'This page is already managed by its business.']);
        }

        if ($this->claims->hasPending($member, $place)) {
            throw ValidationException::withMessages(['role' => "You've already asked to manage this page."]);
        }

        return $this->claims->create([
            'place_id' => $place->id,
            'user_id' => $member->id,
            ...$data,
            'status' => ReviewStatus::Pending,
        ]);
    }
}
