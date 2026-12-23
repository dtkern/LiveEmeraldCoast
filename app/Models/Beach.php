<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\County;
use Carbon\CarbonImmutable;
use Database\Factories\BeachFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named beach with its own page (spec 6.1). Access points join it when
 * they lie within `assign_radius_miles` of its center and, if it has
 * `assign_keywords`, carry one of them in their name.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property int $town_id
 * @property County $county
 * @property string $latitude
 * @property string $longitude
 * @property bool $is_visible
 * @property int|null $merged_into_id
 * @property float $assign_radius_miles
 * @property list<string>|null $assign_keywords
 * @property string|null $nws_office
 * @property int|null $nws_grid_x
 * @property int|null $nws_grid_y
 * @property string|null $nws_zone
 * @property string|null $nws_station
 * @property CarbonImmutable|null $nws_linked_at
 * @property string|null $tide_station
 * @property string|null $water_temp_station
 * @property string|null $uv_zip
 * @property int|null $water_quality_site_id
 * @property-read Town $town
 * @property-read Beach|null $mergedInto
 * @property int|null $main_media_id
 * @property string|null $wikidata
 * @property CarbonImmutable|null $wikimedia_checked_at
 * @property-read WaterQualitySite|null $waterQualitySite
 * @property-read Media|null $mainPhoto
 */
#[Fillable([
    'slug', 'name', 'town_id', 'county', 'latitude', 'longitude', 'is_visible', 'merged_into_id',
    'assign_radius_miles', 'assign_keywords',
    'nws_office', 'nws_grid_x', 'nws_grid_y', 'nws_zone', 'nws_station', 'nws_linked_at',
    'tide_station', 'water_temp_station', 'uv_zip', 'water_quality_site_id', 'main_media_id', 'wikidata', 'wikimedia_checked_at',
])]
final class Beach extends Model
{
    /** @use HasFactory<BeachFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Town, $this>
     */
    public function town(): BelongsTo
    {
        return $this->belongsTo(Town::class);
    }

    /**
     * The access points shown on the beach's map: visible, still in their
     * source and not a duplicate, by access number, then name.
     *
     * @return HasMany<BeachAccessPoint, $this>
     */
    public function accessPoints(): HasMany
    {
        return $this->hasMany(BeachAccessPoint::class)
            ->where('is_visible', true)
            ->whereNull('missing_since')
            ->whereNull('duplicate_of_id')
            ->orderByRaw('access_number IS NULL')
            ->orderByRaw('CAST(access_number AS UNSIGNED)')
            ->orderBy('access_number')
            ->orderBy('name');
    }

    /**
     * Every access point assigned to the beach, hidden ones included.
     *
     * @return HasMany<BeachAccessPoint, $this>
     */
    public function allAccessPoints(): HasMany
    {
        return $this->hasMany(BeachAccessPoint::class);
    }

    /**
     * @return BelongsTo<Beach, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /**
     * The FDOH sampling site whose results the beach page links to.
     *
     * @return BelongsTo<WaterQualitySite, $this>
     */
    public function waterQualitySite(): BelongsTo
    {
        return $this->belongsTo(WaterQualitySite::class);
    }

    /**
     * The photo at the top of the beach's page, picked by the owner from the gallery.
     *
     * @return BelongsTo<Media, $this>
     */
    public function mainPhoto(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'main_media_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'county' => County::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_visible' => 'boolean',
            'assign_radius_miles' => 'float',
            'assign_keywords' => 'array',
            'nws_grid_x' => 'integer',
            'nws_grid_y' => 'integer',
            'nws_linked_at' => 'immutable_datetime',
            'wikimedia_checked_at' => 'immutable_datetime',
        ];
    }
}
