<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConditionsKind;
use Carbon\CarbonImmutable;
use Database\Factories\ConditionsReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The last good answer of a source for one station, as the DTO of its kind
 * (`app/Data/Conditions`) stores it. A failed fetch leaves it alone.
 *
 * @property int $id
 * @property ConditionsKind $kind
 * @property string $station
 * @property array<string, mixed> $payload
 * @property CarbonImmutable $fetched_at
 */
#[Fillable(['kind', 'station', 'payload', 'fetched_at'])]
final class ConditionsReading extends Model
{
    /** @use HasFactory<ConditionsReadingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ConditionsKind::class,
            'payload' => 'array',
            'fetched_at' => 'immutable_datetime',
        ];
    }
}
