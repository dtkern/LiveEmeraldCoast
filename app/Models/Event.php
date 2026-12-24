<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasSeoFields;
use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Enums\ReviewStatus;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something happening on the coast, with its own page (spec 6.3): imported
 * from a source, submitted by a member, or added by the owner. Times are
 * stored in UTC; every event has an end (estimated 2 hours after the start
 * when the source gives none). Which events are listed is
 * EventRepository::listed().
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string|null $description
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property bool $end_is_estimated
 * @property bool $is_all_day
 * @property bool $time_tba
 * @property EventStatus $status
 * @property string|null $venue_name
 * @property string|null $address
 * @property int $town_id
 * @property string $latitude
 * @property string $longitude
 * @property string|null $url
 * @property int|null $image_media_id
 * @property string|null $image_url
 * @property string|null $price_text
 * @property ImportSource|null $import_source
 * @property string|null $external_id
 * @property int|null $submitted_by_id
 * @property ReviewStatus $review_status
 * @property string|null $review_note
 * @property CarbonImmutable|null $reviewed_at
 * @property bool $is_visible
 * @property CarbonImmutable|null $missing_since
 * @property int|null $duplicate_of_id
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
 * @property-read Media|null $image
 * @property-read User|null $submittedBy
 * @property-read Event|null $duplicateOf
 * @property-read Collection<int, Event> $duplicates
 */
#[Fillable([
    'slug', 'title', 'description',
    'starts_at', 'ends_at', 'end_is_estimated', 'is_all_day', 'time_tba', 'status',
    'venue_name', 'address', 'town_id', 'latitude', 'longitude',
    'url', 'image_media_id', 'image_url', 'price_text',
    'import_source', 'external_id', 'submitted_by_id',
    'review_status', 'review_note', 'reviewed_at',
    'is_visible', 'missing_since', 'duplicate_of_id', 'locked_fields',
    'seo_title', 'seo_description', 'canonical_url', 'noindex', 'og_title', 'og_description', 'og_image_media_id',
])]
final class Event extends Model implements HasSeoFields
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * The fields the owner edits on an imported event and the import then
     * leaves alone.
     */
    public const array LOCKABLE = [
        'title', 'description', 'starts_at', 'ends_at', 'is_all_day', 'status',
        'venue_name', 'address', 'town_id', 'latitude', 'longitude',
        'url', 'image_url', 'price_text', 'is_visible', 'duplicate_of_id',
    ];

    /**
     * The fields that make up an event's time: locking one locks them all, so
     * an import never pairs the owner's end with the source's start.
     */
    public const array TIME_FIELDS = ['starts_at', 'ends_at', 'is_all_day', 'end_is_estimated', 'time_tba'];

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
     * @return BelongsTo<Media, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_media_id');
    }

    /**
     * The member who shared it.
     *
     * @return BelongsTo<User, $this>
     */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    /**
     * The canonical event this one repeats.
     *
     * @return BelongsTo<Event, $this>
     */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'duplicate_of_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'end_is_estimated' => 'boolean',
            'is_all_day' => 'boolean',
            'time_tba' => 'boolean',
            'status' => EventStatus::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'import_source' => ImportSource::class,
            'review_status' => ReviewStatus::class,
            'reviewed_at' => 'immutable_datetime',
            'is_visible' => 'boolean',
            'missing_since' => 'immutable_datetime',
            'locked_fields' => 'array',
            'noindex' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
