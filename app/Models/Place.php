<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasSeoFields;
use App\Enums\PlaceCategory;
use App\Enums\PlaceKind;
use Carbon\CarbonImmutable;
use Database\Factories\PlaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place to eat, to stay or to visit (spec 6.2): imported from
 * OpenStreetMap or added by the owner. Which places are listed is
 * PlaceRepository::listed(). The owner (or a claimant) locks the fields
 * they edit, and an import never changes a locked field.
 *
 * @property int $id
 * @property PlaceKind $kind
 * @property PlaceCategory $category
 * @property string $name
 * @property string $slug
 * @property string|null $osm_type
 * @property int|null $osm_id
 * @property list<string>|null $cuisine
 * @property string|null $brand
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $opening_hours
 * @property string|null $wikidata
 * @property string|null $google_place_id
 * @property string|null $description
 * @property int $town_id
 * @property string $latitude
 * @property string $longitude
 * @property int|null $main_media_id
 * @property int|null $claimed_by_id
 * @property bool $is_visible
 * @property CarbonImmutable|null $missing_since
 * @property CarbonImmutable|null $hidden_by_reports_at
 * @property list<string>|null $locked_fields
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $canonical_url
 * @property bool $noindex
 * @property string|null $og_title
 * @property string|null $og_description
 * @property int|null $og_image_media_id
 * @property CarbonImmutable|null $wikimedia_checked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Town $town
 * @property-read Media|null $mainPhoto
 * @property-read User|null $claimedBy
 * @property-read Collection<int, PlaceReport> $reports
 * @property-read Collection<int, PlaceClaim> $claims
 */
#[Fillable([
    'kind', 'category', 'name', 'slug', 'osm_type', 'osm_id',
    'cuisine', 'brand', 'address', 'phone', 'website', 'opening_hours', 'wikidata', 'google_place_id', 'description',
    'town_id', 'latitude', 'longitude', 'main_media_id', 'claimed_by_id',
    'is_visible', 'missing_since', 'hidden_by_reports_at', 'locked_fields', 'wikimedia_checked_at',
    'seo_title', 'seo_description', 'canonical_url', 'noindex', 'og_title', 'og_description', 'og_image_media_id',
])]
final class Place extends Model implements HasSeoFields
{
    /** @use HasFactory<PlaceFactory> */
    use HasFactory;

    /** The fields the owner or a claimant can lock against the import. */
    public const array LOCKABLE_FIELDS = [
        'name', 'kind', 'cuisine', 'address', 'phone', 'website', 'opening_hours', 'description',
        'town_id', 'latitude', 'longitude', 'is_visible', 'main_media_id',
    ];

    public function seoField(string $name): mixed
    {
        return $this->getAttribute($name);
    }

    /**
     * Its OpenStreetMap page, or null for the owner's own place.
     */
    public function osmUrl(): ?string
    {
        return $this->osm_id === null ? null : "https://www.openstreetmap.org/{$this->osm_type}/{$this->osm_id}";
    }

    /**
     * @return HasMany<PlaceReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(PlaceReport::class);
    }

    /**
     * @return HasMany<PlaceClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(PlaceClaim::class);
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
    public function mainPhoto(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'main_media_id');
    }

    /**
     * The member who claimed the place's page (Task 8).
     *
     * @return BelongsTo<User, $this>
     */
    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PlaceKind::class,
            'category' => PlaceCategory::class,
            'osm_id' => 'integer',
            'cuisine' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_visible' => 'boolean',
            'missing_since' => 'immutable_datetime',
            'hidden_by_reports_at' => 'immutable_datetime',
            'wikimedia_checked_at' => 'immutable_datetime',
            'locked_fields' => 'array',
            'noindex' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
