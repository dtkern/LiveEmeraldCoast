<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReviewStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GalleryPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A member's photo of a town or a beach, shown in that page's gallery once
 * the owner approves it (a trusted member's right away). The member
 * confirmed it is theirs to share.
 *
 * @property int $id
 * @property int $media_id
 * @property string $subject_type
 * @property int $subject_id
 * @property int $user_id
 * @property string|null $caption
 * @property ReviewStatus $review_status
 * @property string|null $review_note
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable $rights_confirmed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Media $media
 * @property-read User $user
 * @property-read Model|null $subject  a Town or a Beach (null once it is gone)
 */
#[Fillable([
    'media_id', 'subject_type', 'subject_id', 'user_id', 'caption',
    'review_status', 'review_note', 'reviewed_at', 'rights_confirmed_at',
])]
final class GalleryPhoto extends Model
{
    /** @use HasFactory<GalleryPhotoFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    protected function casts(): array
    {
        return [
            'review_status' => ReviewStatus::class,
            'reviewed_at' => 'immutable_datetime',
            'rights_confirmed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
