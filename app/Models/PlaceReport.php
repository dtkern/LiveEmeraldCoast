<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlaceReportReason;
use App\Enums\PlaceReportStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PlaceReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visitor's report of a problem with a place.
 *
 * @property int $id
 * @property int $place_id
 * @property PlaceReportReason $reason
 * @property string|null $note
 * @property PlaceReportStatus $status
 * @property string $reporter_hash
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Place $place
 */
#[Fillable(['place_id', 'reason', 'note', 'status', 'reporter_hash', 'resolved_at'])]
final class PlaceReport extends Model
{
    /** @use HasFactory<PlaceReportFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Place, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => PlaceReportReason::class,
            'status' => PlaceReportStatus::class,
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
