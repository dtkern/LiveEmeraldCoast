<?php

declare(strict_types=1);

namespace App\Actions\PlaceClaim;

use App\Enums\ReviewStatus;
use App\Models\PlaceClaim;
use App\Notifications\SubmissionReviewed;
use App\Repositories\PlaceClaimRepository;
use Illuminate\Support\Facades\Validator;

/**
 * The owner declines a claim, with an optional note the member reads in
 * the mail and in their list.
 */
final readonly class RejectPlaceClaimAction
{
    public const int NOTE_MAX = 500;

    public function __construct(private PlaceClaimRepository $claims) {}

    public function execute(PlaceClaim $claim, ?string $note): PlaceClaim
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:'.self::NOTE_MAX]])->validate();

        $claim = $this->claims->update($claim, ['status' => ReviewStatus::Rejected, 'reviewed_at' => now(), 'review_note' => $note]);

        $claim->user->notify(new SubmissionReviewed('claim', $claim->place->name, false, $note, null));

        return $claim;
    }
}
