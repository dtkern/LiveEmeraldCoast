<?php

declare(strict_types=1);

namespace App\Actions\GalleryPhoto;

use App\Enums\MediaSource;
use App\Enums\ReviewStatus;
use App\Models\Beach;
use App\Models\Media;
use App\Models\User;
use App\Repositories\GalleryPhotoRepository;
use App\Repositories\MediaRepository;
use App\Services\Media\MediaUploader;
use Illuminate\Support\Facades\Storage;

/**
 * The browser suite's gallery: the member's photos are cleared, then one
 * approved photo of the beach, a generated 1200 × 800 picture credited to
 * the member (made once and kept). Only `lec:browser:seed` runs it.
 */
final readonly class SeedBrowserPhotoAction
{
    public const string ALT = 'E2E Navarre Beach photo';

    public function __construct(
        private GalleryPhotoRepository $photos,
        private MediaRepository $media,
        private MediaUploader $uploader,
    ) {}

    public function execute(User $member, Beach $beach): void
    {
        foreach ($this->photos->ofMember($member)->get() as $photo) {
            $this->photos->delete($photo);
        }

        $this->photos->create([
            'media_id' => $this->picture($member)->id,
            'subject_type' => $beach->getMorphClass(),
            'subject_id' => $beach->id,
            'user_id' => $member->id,
            'caption' => 'E2E sunset over the pier',
            'review_status' => ReviewStatus::Approved,
            'reviewed_at' => now(),
            'rights_confirmed_at' => now(),
        ]);
    }

    private function picture(User $member): Media
    {
        $existing = $this->media->findByAlt(self::ALT);

        if ($existing !== null && Storage::disk(Media::DISK)->exists($existing->path)) {
            return $existing;
        }

        return $this->uploader->store(self::png(), MediaSource::Member, alt: self::ALT, credit: $member->name, field: 'photos');
    }

    /**
     * A 1200 × 800 PNG: a sky-to-sea gradient.
     */
    private static function png(): string
    {
        $image = imagecreatetruecolor(1200, 800);

        for ($y = 0; $y < 800; $y++) {
            $ratio = $y / 799;
            $color = (int) imagecolorallocate($image, (int) (168 - 156 * $ratio), (int) (236 - 125 * $ratio), (int) (227 - 112 * $ratio));
            imageline($image, 0, $y, 1199, $y, $color);
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
