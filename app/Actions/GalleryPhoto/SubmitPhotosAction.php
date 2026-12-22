<?php

declare(strict_types=1);

namespace App\Actions\GalleryPhoto;

use App\Enums\MediaSource;
use App\Enums\PhotoSubject;
use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Town;
use App\Models\User;
use App\Repositories\BeachRepository;
use App\Repositories\GalleryPhotoRepository;
use App\Repositories\TownRepository;
use App\Services\Media\MediaUploader;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member shares photos of a visible town or beach: they confirm the
 * photos are theirs, send 1 to `photos_per_upload` at a time and at most
 * `daily_photo_limit` a day. Each becomes a member picture credited to
 * the member, waiting for review unless the member is trusted.
 */
final readonly class SubmitPhotosAction
{
    public const int CAPTION_MAX = 200;

    public function __construct(
        private GalleryPhotoRepository $photos,
        private TownRepository $towns,
        private BeachRepository $beaches,
        private MediaUploader $uploader,
    ) {}

    /**
     * @param  list<string>  $photos  the photos' bytes
     * @return list<GalleryPhoto>
     */
    public function execute(User $member, PhotoSubject $subject, int $subjectId, array $photos, ?string $caption, bool $rightsConfirmed): array
    {
        if (! $rightsConfirmed) {
            throw ValidationException::withMessages(['rights' => 'Please confirm the photos are yours.']);
        }

        $place = $this->place($subject, $subjectId);
        $perUpload = (int) config('lec.events.members.photos_per_upload');
        $daily = (int) config('lec.events.members.daily_photo_limit');
        $caption = $caption === null || trim($caption) === '' ? null : trim($caption);

        if ($photos === [] || count($photos) > $perUpload) {
            throw ValidationException::withMessages(['photos' => "Choose up to {$perUpload} photos at a time."]);
        }

        if ($caption !== null && mb_strlen($caption) > self::CAPTION_MAX) {
            throw ValidationException::withMessages(['caption' => 'The caption may not be longer than '.self::CAPTION_MAX.' characters.']);
        }

        if ($this->photos->countByMemberSince($member, now()->toImmutable()->subDay()) + count($photos) > $daily) {
            throw ValidationException::withMessages(['photos' => "You can share up to {$daily} photos a day. Please try again tomorrow."]);
        }

        $media = array_map(fn (string $bytes) => $this->uploader->store(
            $bytes,
            MediaSource::Member,
            alt: $caption ?? "{$place->name}, photo by {$member->name}",
            credit: $member->name,
            field: 'photos',
        ), $photos);

        $created = DB::transaction(fn (): array => array_map(fn ($picture): GalleryPhoto => $this->photos->create([
            'media_id' => $picture->id,
            'subject_type' => $subject->value,
            'subject_id' => $place->id,
            'user_id' => $member->id,
            'caption' => $caption,
            'review_status' => $member->is_trusted ? ReviewStatus::Approved : ReviewStatus::Pending,
            'reviewed_at' => $member->is_trusted ? now() : null,
            'rights_confirmed_at' => now(),
        ]), $media));

        if ($member->is_trusted) {
            SiteContentChanged::dispatch();
        }

        return $created;
    }

    private function place(PhotoSubject $subject, int $id): Town|Beach
    {
        $place = match ($subject) {
            PhotoSubject::Town => $this->towns->find($id),
            PhotoSubject::Beach => $this->beaches->find($id),
        };

        if ($place === null || ! $place->is_visible) {
            throw ValidationException::withMessages(['place' => 'Pick a town or beach that is shown on the site.']);
        }

        return $place;
    }
}
