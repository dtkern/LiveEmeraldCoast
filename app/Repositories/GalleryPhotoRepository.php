<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ReviewStatus;
use App\Models\GalleryPhoto;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads and writes of members' gallery photos.
 */
final class GalleryPhotoRepository
{
    /**
     * The approved photos of a town or beach, newest approval first, with their pictures.
     *
     * @return Collection<int, GalleryPhoto>
     */
    public function approvedFor(Model $subject, int $limit = 12): Collection
    {
        return GalleryPhoto::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('review_status', ReviewStatus::Approved)
            ->with('media')
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Builder<GalleryPhoto>
     */
    public function ofMember(User $member): Builder
    {
        return GalleryPhoto::query()->where('user_id', $member->id);
    }

    /**
     * Every photo, for the owner's list.
     *
     * @return Builder<GalleryPhoto>
     */
    public function query(): Builder
    {
        return GalleryPhoto::query();
    }

    public function pendingCount(): int
    {
        return GalleryPhoto::query()->where('review_status', ReviewStatus::Pending)->count();
    }

    public function countByMemberSince(User $member, CarbonImmutable $since): int
    {
        return GalleryPhoto::query()->where('user_id', $member->id)->where('created_at', '>=', $since)->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): GalleryPhoto
    {
        return GalleryPhoto::query()->create($attributes);
    }

    public function delete(GalleryPhoto $photo): void
    {
        $photo->delete();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(GalleryPhoto $photo, array $attributes): GalleryPhoto
    {
        $photo->fill($attributes)->save();

        return $photo;
    }
}
