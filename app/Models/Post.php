<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasSeoFields;
use App\Enums\PublishStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A blog post. It is public ("live") once published and its publish date
 * has come; published with a future date, it is scheduled.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string|null $excerpt
 * @property int|null $cover_media_id
 * @property string $body_html
 * @property int|null $post_category_id
 * @property PublishStatus $status
 * @property CarbonImmutable|null $published_at
 * @property string|null $sponsored_by
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $canonical_url
 * @property bool $noindex
 * @property string|null $og_title
 * @property string|null $og_description
 * @property int|null $og_image_media_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PostCategory|null $category
 * @property-read Media|null $cover
 */
#[Fillable([
    'slug', 'title', 'excerpt', 'cover_media_id', 'body_html', 'post_category_id', 'status', 'published_at', 'sponsored_by',
    'seo_title', 'seo_description', 'canonical_url', 'noindex', 'og_title', 'og_description', 'og_image_media_id',
])]
final class Post extends Model implements HasSeoFields
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    public function seoField(string $name): mixed
    {
        return $this->getAttribute($name);
    }

    public function isLive(): bool
    {
        return $this->status === PublishStatus::Published
            && $this->published_at !== null
            && $this->published_at->lessThanOrEqualTo(now());
    }

    public function isScheduled(): bool
    {
        return $this->status === PublishStatus::Published
            && $this->published_at !== null
            && $this->published_at->greaterThan(now());
    }

    /**
     * Draft, Scheduled or Published, as the owner reads it.
     */
    public function statusLabel(): string
    {
        return $this->isScheduled() ? 'Scheduled' : $this->status->label();
    }

    /**
     * @return BelongsTo<PostCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class, 'post_category_id');
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PublishStatus::class,
            'noindex' => 'boolean',
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
