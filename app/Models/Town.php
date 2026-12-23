<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\County;
use Carbon\CarbonImmutable;
use Database\Factories\TownFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A town of the Emerald Coast, with its approximate center.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property County $county
 * @property string $latitude
 * @property string $longitude
 * @property bool $is_visible
 * @property int|null $main_media_id
 * @property string|null $wikidata
 * @property CarbonImmutable|null $wikimedia_checked_at
 * @property-read Collection<int, Area> $areas
 * @property-read Media|null $mainPhoto
 */
#[Fillable(['slug', 'name', 'county', 'latitude', 'longitude', 'is_visible', 'main_media_id', 'wikidata', 'wikimedia_checked_at'])]
final class Town extends Model
{
    /** @use HasFactory<TownFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<Area, $this>
     */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class)->orderBy('areas.position');
    }

    /**
     * The photo at the top of the town's page, picked by the owner from the gallery.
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
            'wikimedia_checked_at' => 'immutable_datetime',
        ];
    }
}
