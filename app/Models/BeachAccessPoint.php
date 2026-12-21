<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccessPointSource;
use App\Enums\County;
use Carbon\CarbonImmutable;
use Database\Factories\BeachAccessPointFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A public way onto the beach, imported from a source or added by the owner.
 * Shown on its beach's map, never on a page of its own. `null` amenities
 * mean unknown. `locked_fields` lists what the owner changed and the import
 * leaves alone.
 *
 * @property int $id
 * @property AccessPointSource $source
 * @property string|null $external_id
 * @property int|null $beach_id
 * @property string $name
 * @property string|null $area_name
 * @property string|null $access_number
 * @property bool|null $is_regional
 * @property string|null $address
 * @property County $county
 * @property string $latitude
 * @property string $longitude
 * @property bool|null $has_parking
 * @property bool|null $parking_fee
 * @property bool|null $has_restrooms
 * @property bool|null $has_showers
 * @property bool|null $has_walkover
 * @property bool|null $is_ada
 * @property bool|null $has_lifeguard
 * @property bool|null $allows_dogs
 * @property int|null $parking_spaces
 * @property bool $is_visible
 * @property CarbonImmutable|null $missing_since
 * @property int|null $duplicate_of_id
 * @property list<string>|null $locked_fields
 * @property-read Beach|null $beach
 * @property-read BeachAccessPoint|null $duplicateOf
 */
#[Fillable([
    'source', 'external_id', 'beach_id', 'name', 'area_name', 'access_number', 'is_regional', 'address', 'county',
    'latitude', 'longitude', 'has_parking', 'parking_fee', 'has_restrooms', 'has_showers', 'has_walkover', 'is_ada',
    'has_lifeguard', 'allows_dogs', 'parking_spaces', 'is_visible', 'missing_since', 'duplicate_of_id', 'locked_fields',
])]
final class BeachAccessPoint extends Model
{
    /** @use HasFactory<BeachAccessPointFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Beach, $this>
     */
    public function beach(): BelongsTo
    {
        return $this->belongsTo(Beach::class);
    }

    /**
     * @return BelongsTo<BeachAccessPoint, $this>
     */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => AccessPointSource::class,
            'county' => County::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_regional' => 'boolean',
            'has_parking' => 'boolean',
            'parking_fee' => 'boolean',
            'has_restrooms' => 'boolean',
            'has_showers' => 'boolean',
            'has_walkover' => 'boolean',
            'is_ada' => 'boolean',
            'has_lifeguard' => 'boolean',
            'allows_dogs' => 'boolean',
            'parking_spaces' => 'integer',
            'is_visible' => 'boolean',
            'missing_since' => 'immutable_datetime',
            'locked_fields' => 'array',
        ];
    }
}
