<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasSeoFields;
use App\Enums\ActivityCategory;
use App\Enums\ActivitySource;
use Carbon\CarbonImmutable;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bookable tour or activity from a partner (Viator), shown as a preview
 * whose "Book" button opens the partner's page. Its picture is linked,
 * never copied. Which activities are listed is ActivityRepository::listed().
 *
 * @property int $id
 * @property ActivitySource $source
 * @property string $external_id
 * @property string $title
 * @property string $slug
 * @property ActivityCategory $category
 * @property string|null $summary
 * @property string|null $image_url
 * @property string|null $rating
 * @property int $review_count
 * @property string|null $price_from
 * @property string $currency
 * @property int|null $duration_minutes
 * @property string $booking_url
 * @property int $town_id
 * @property string $latitude
 * @property string $longitude
 * @property bool $is_visible
 * @property CarbonImmutable|null $missing_since
 * @property list<string>|null $locked_fields
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $canonical_url
 * @property bool $noindex
 * @property string|null $og_title
 * @property string|null $og_description
 * @property int|null $og_image_media_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Town $town
 */
#[Fillable([
    'source', 'external_id', 'title', 'slug', 'category', 'summary',
    'image_url', 'rating', 'review_count', 'price_from', 'currency', 'duration_minutes', 'booking_url',
    'town_id', 'latitude', 'longitude', 'is_visible', 'missing_since', 'locked_fields',
    'seo_title', 'seo_description', 'canonical_url', 'noindex', 'og_title', 'og_description', 'og_image_media_id',
])]
final class Activity extends Model implements HasSeoFields
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    /** The fields the owner can lock against the import. */
    public const array LOCKABLE_FIELDS = ['title', 'category', 'summary', 'is_visible', 'town_id'];

    public function seoField(string $name): mixed
    {
        return $this->getAttribute($name);
    }

    /**
     * @return BelongsTo<Town, $this>
     */
    public function town(): BelongsTo
    {
        return $this->belongsTo(Town::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ActivitySource::class,
            'category' => ActivityCategory::class,
            'rating' => 'decimal:1',
            'review_count' => 'integer',
            'price_from' => 'decimal:2',
            'duration_minutes' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_visible' => 'boolean',
            'missing_since' => 'immutable_datetime',
            'locked_fields' => 'array',
            'noindex' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
