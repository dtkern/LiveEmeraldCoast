<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RedTideLevel;
use Carbon\CarbonImmutable;
use Database\Factories\RedTideSampleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One FWC water sample tested for red tide. Kept 30 days.
 *
 * @property int $id
 * @property string $hab_id
 * @property CarbonImmutable $sampled_on
 * @property string $location
 * @property string $county
 * @property string $latitude
 * @property string $longitude
 * @property RedTideLevel $level
 */
#[Fillable(['hab_id', 'sampled_on', 'location', 'county', 'latitude', 'longitude', 'level'])]
final class RedTideSample extends Model
{
    /** @use HasFactory<RedTideSampleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sampled_on' => 'immutable_date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'level' => RedTideLevel::class,
        ];
    }
}
