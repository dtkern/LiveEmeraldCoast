<?php

declare(strict_types=1);

namespace App\Actions\GalleryPhoto;

use App\Enums\ReviewStatus;
use App\Models\GalleryPhoto;
use App\Notifications\SubmissionReviewed;
use App\Repositories\GalleryPhotoRepository;
use App\Support\PhotoPlace;
use Illuminate\Support\Facades\Validator;

/**
 * The owner does not approve a member's photo, with an optional note the
 * member reads in the mail and in their list.
 */
final readonly class RejectPhotoAction
{
    public const int NOTE_MAX = 500;

    public function __construct(private GalleryPhotoRepository $photos) {}

    public function execute(GalleryPhoto $photo, ?string $note): GalleryPhoto
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:'.self::NOTE_MAX]])->validate();

        $photo = $this->photos->update($photo, ['review_status' => ReviewStatus::Rejected, 'reviewed_at' => now(), 'review_note' => $note]);

        $photo->user->notify(new SubmissionReviewed('photo', PhotoPlace::name($photo), false, $note, null));

        return $photo;
    }
}
