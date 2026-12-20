<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasSeoFields;
use App\Enums\PageKind;
use App\Enums\PublishStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A page built from sections: the home page, an owner page at /{slug}, or
 * the intro content of a town or area page.
 *
 * @property int $id
 * @property PageKind $kind
 * @property string|null $slug
 * @property string $title
 * @property list<array{type: string, variant: string, data: array<string, mixed>}> $sections
 * @property PublishStatus $status
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property bool $show_in_nav
 * @property string|null $nav_label
 * @property int $nav_position
 * @property string|null $sponsored_by
 * @property CarbonImmutable|null $published_at
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $canonical_url
 * @property bool $noindex
 * @property string|null $og_title
 * @property string|null $og_description
 * @property int|null $og_image_media_id
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'kind', 'slug', 'title', 'sections', 'status', 'subject_type', 'subject_id',
    'show_in_nav', 'nav_label', 'nav_position', 'sponsored_by', 'published_at',
    'seo_title', 'seo_description', 'canonical_url', 'noindex', 'og_title', 'og_description', 'og_image_media_id',
])]
final class Page extends Model implements HasSeoFields
{
    /** @use HasFactory<PageFactory> */
    use HasFactory;

    public function seoField(string $name): mixed
    {
        return $this->getAttribute($name);
    }

    public function isPublished(): bool
    {
        return $this->status === PublishStatus::Published;
    }

    /**
     * The town or area an intro page belongs to.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'og_image_media_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PageKind::class,
            'status' => PublishStatus::class,
            'sections' => 'array',
            'show_in_nav' => 'boolean',
            'nav_position' => 'integer',
            'noindex' => 'boolean',
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
