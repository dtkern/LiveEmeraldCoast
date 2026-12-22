<?php

declare(strict_types=1);

namespace App\Actions\GalleryPhoto;

use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Models\GalleryPhoto;
use App\Notifications\SubmissionReviewed;
use App\Repositories\GalleryPhotoRepository;
use App\Support\PhotoPlace;

/**
 * The owner approves a member's photo: it joins the place's gallery and
 * the member hears so, with a link to the place.
 */
final readonly class ApprovePhotoAction
{
    public function __construct(private GalleryPhotoRepository $photos) {}

    public function execute(GalleryPhoto $photo): GalleryPhoto
    {
        $photo = $this->photos->update($photo, ['review_status' => ReviewStatus::Approved, 'reviewed_at' => now(), 'review_note' => null]);

        SiteContentChanged::dispatch();
        $photo->user->notify(new SubmissionReviewed('photo', PhotoPlace::name($photo), true, null, PhotoPlace::url($photo)));

        return $photo;
    }
}
