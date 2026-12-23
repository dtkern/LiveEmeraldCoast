<?php

declare(strict_types=1);

namespace App\Actions\PlaceClaim;

use App\Enums\ReviewStatus;
use App\Models\PlaceClaim;
use App\Notifications\SubmissionReviewed;
use App\Repositories\PlaceClaimRepository;
use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;

/**
 * The owner approves a claim: the member manages the place from now on,
 * the place's other waiting claims are declined, and everyone is told.
 */
final readonly class ApprovePlaceClaimAction
{
    public const string OTHERS_NOTE = 'Someone else from the business manages this page now.';

    public function __construct(
        private PlaceClaimRepository $claims,
        private PlaceRepository $places,
    ) {}

    public function execute(PlaceClaim $claim): PlaceClaim
    {
        $others = DB::transaction(function () use ($claim) {
            $this->claims->update($claim, ['status' => ReviewStatus::Approved, 'reviewed_at' => now(), 'review_note' => null]);
            $this->places->update($claim->place, ['claimed_by_id' => $claim->user_id]);
            $others = $this->claims->otherPending($claim);

            foreach ($others as $other) {
                $this->claims->update($other, ['status' => ReviewStatus::Rejected, 'reviewed_at' => now(), 'review_note' => self::OTHERS_NOTE]);
            }

            return $others;
        });

        $claim->user->notify(new SubmissionReviewed('claim', $claim->place->name, true, null, url('/account/places')));

        foreach ($others as $other) {
            $other->user->notify(new SubmissionReviewed('claim', $other->place->name, false, self::OTHERS_NOTE, null));
        }

        return $claim;
    }
}
