<?php

declare(strict_types=1);

namespace App\Actions\GalleryPhoto;

use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Town;
use App\Models\User;
use App\Repositories\BeachRepository;
use App\Repositories\GalleryPhotoRepository;
use App\Repositories\TownRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Takes a photo out of its gallery (the owner, or the member who shared
 * it). When it was the place's main photo, the place has none again.
 */
final readonly class RemovePhotoAction
{
    public function __construct(
        private GalleryPhotoRepository $photos,
        private TownRepository $towns,
        private BeachRepository $beaches,
    ) {}

    public function execute(GalleryPhoto $photo, ?User $byMember = null): GalleryPhoto
    {
        if ($byMember !== null && $photo->user_id !== $byMember->id) {
            throw new AuthorizationException('Only your own photo can be removed.');
        }

        $photo = DB::transaction(function () use ($photo): GalleryPhoto {
            $subject = $photo->subject;

            if ($subject instanceof Town && $subject->main_media_id === $photo->media_id) {
                $this->towns->update($subject, ['main_media_id' => null]);
            }

            if ($subject instanceof Beach && $subject->main_media_id === $photo->media_id) {
                $this->beaches->update($subject, ['main_media_id' => null]);
            }

            return $this->photos->update($photo, ['review_status' => ReviewStatus::Removed]);
        });

        SiteContentChanged::dispatch();

        return $photo;
    }
}
