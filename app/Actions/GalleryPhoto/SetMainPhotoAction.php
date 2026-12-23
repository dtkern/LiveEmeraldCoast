<?php

declare(strict_types=1);

namespace App\Actions\GalleryPhoto;

use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Town;
use App\Repositories\BeachRepository;
use App\Repositories\TownRepository;
use Illuminate\Validation\ValidationException;

/**
 * The owner puts an approved gallery photo at the top of its town's or
 * beach's page.
 */
final readonly class SetMainPhotoAction
{
    public function __construct(
        private TownRepository $towns,
        private BeachRepository $beaches,
    ) {}

    public function execute(GalleryPhoto $photo): void
    {
        if ($photo->review_status !== ReviewStatus::Approved) {
            throw ValidationException::withMessages(['photo' => 'Only an approved photo can be the main photo.']);
        }

        $subject = $photo->subject;

        match (true) {
            $subject instanceof Town => $this->towns->update($subject, ['main_media_id' => $photo->media_id]),
            $subject instanceof Beach => $this->beaches->update($subject, ['main_media_id' => $photo->media_id]),
            default => throw ValidationException::withMessages(['photo' => 'The photo\'s place no longer exists.']),
        };

        SiteContentChanged::dispatch();
    }
}
