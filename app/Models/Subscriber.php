<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriberStatus;
use App\Enums\SuppressionReason;
use Carbon\CarbonImmutable;
use Database\Factories\SubscriberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A newsletter subscriber: an address (trimmed, lowercased), its home area
 * edition and any extra areas. Subscribed only once the address confirmed.
 *
 * @property int $id
 * @property string $email
 * @property int $home_area_id
 * @property SubscriberStatus $status
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $unsubscribed_at
 * @property CarbonImmutable|null $suppressed_at
 * @property SuppressionReason|null $suppressed_reason
 * @property int $soft_bounce_count soft bounces in a row (a delivery resets it)
 * @property CarbonImmutable|null $confirmation_sent_at
 * @property string|null $source the path the signup form was on
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Area $homeArea
 * @property-read Collection<int, Area> $extraAreas
 */
#[Fillable(['email', 'home_area_id', 'status', 'confirmed_at', 'unsubscribed_at', 'suppressed_at', 'suppressed_reason', 'soft_bounce_count', 'confirmation_sent_at', 'source'])]
final class Subscriber extends Model
{
    /** @use HasFactory<SubscriberFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Area, $this>
     */
    public function homeArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'home_area_id');
    }

    /**
     * @return BelongsToMany<Area, $this>
     */
    public function extraAreas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriberStatus::class,
            'confirmed_at' => 'immutable_datetime',
            'unsubscribed_at' => 'immutable_datetime',
            'suppressed_at' => 'immutable_datetime',
            'suppressed_reason' => SuppressionReason::class,
            'soft_bounce_count' => 'integer',
            'confirmation_sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
