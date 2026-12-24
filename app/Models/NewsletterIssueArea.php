<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\NewsletterIssueAreaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One area's part of an issue: what the build picked for it (ids only, so
 * the send can drop what went stale), the owner's note for the area and a
 * place pinned to the first "Places to try" spot.
 *
 * @property int $id
 * @property int $newsletter_issue_id
 * @property int $area_id
 * @property string|null $note_html purified
 * @property int|null $note_media_id
 * @property int|null $pinned_place_id
 * @property array<int, int|string>|null $event_ids every listed event of the window, by start (at most 200); read through eventIds()
 * @property array<int, int|string>|null $place_ids at most 3; read through placeIds()
 * @property int|null $activity_id
 * @property int|null $home_ad_id
 * @property int|null $extra_ad_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read NewsletterIssue $issue
 * @property-read Area $area
 * @property-read Place|null $pinnedPlace
 * @property-read Media|null $noteMedia
 */
#[Fillable(['newsletter_issue_id', 'area_id', 'note_html', 'note_media_id', 'pinned_place_id', 'event_ids', 'place_ids', 'activity_id', 'home_ad_id', 'extra_ad_id'])]
final class NewsletterIssueArea extends Model
{
    /** @use HasFactory<NewsletterIssueAreaFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<NewsletterIssue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(NewsletterIssue::class, 'newsletter_issue_id');
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return BelongsTo<Place, $this>
     */
    public function pinnedPlace(): BelongsTo
    {
        return $this->belongsTo(Place::class, 'pinned_place_id');
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function noteMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'note_media_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_ids' => 'array',
            'place_ids' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return list<int>
     */
    public function eventIds(): array
    {
        return array_values(array_map(intval(...), $this->event_ids ?? []));
    }

    /**
     * @return list<int>
     */
    public function placeIds(): array
    {
        return array_values(array_map(intval(...), $this->place_ids ?? []));
    }
}
