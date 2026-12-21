<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\County;
use Carbon\CarbonImmutable;
use Database\Factories\WaterQualitySiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A Florida Department of Health beach sampling site. Its results are on
 * FDOH's own pages (`results_url`), which the site links to and never reads.
 *
 * @property int $id
 * @property string $station_id
 * @property string $name
 * @property County $county
 * @property string $latitude
 * @property string $longitude
 * @property bool $is_active
 * @property string $results_url
 * @property CarbonImmutable|null $missing_since
 */
#[Fillable(['station_id', 'name', 'county', 'latitude', 'longitude', 'is_active', 'results_url', 'missing_since'])]
final class WaterQualitySite extends Model
{
    /** @use HasFactory<WaterQualitySiteFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'county' => County::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_active' => 'boolean',
            'missing_since' => 'immutable_datetime',
        ];
    }
}
