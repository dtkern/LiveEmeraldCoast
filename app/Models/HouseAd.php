<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdSlot;
use Carbon\CarbonImmutable;
use Database\Factories\HouseAdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One of the owner's own ads: a sponsored card (photo, headline, a line of
 * text, a button) shown in its slots and areas between its dates (coast
 * dates, inclusive). `name` is the owner's label and never shows.
 *
 * @property int $id
 * @property string $name
 * @property string $headline
 * @property string $body
 * @property string $button_label
 * @property string $url
 * @property int $media_id
 * @property Collection<int, AdSlot> $slots
 * @property list<int>|null $area_ids null or empty: every area
 * @property list<string>|null $categories AdCategories keys; null or empty: every category page
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Media $media
 */
#[Fillable(['name', 'headline', 'body', 'button_label', 'url', 'media_id', 'slots', 'area_ids', 'categories', 'starts_on', 'ends_on', 'is_active'])]
final class HouseAd extends Model
{
    /** @use HasFactory<HouseAdFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slots' => AsEnumCollection::of(AdSlot::class),
            'area_ids' => 'array',
            'categories' => 'array',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'is_active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
