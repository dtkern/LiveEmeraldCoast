<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IssueStatus;
use Carbon\CarbonImmutable;
use Database\Factories\NewsletterIssueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One week's newsletter, named by the Thursday it sends on (a coast date).
 * Its picks live per area (NewsletterIssueArea); the issue holds the note
 * for everyone, the optional subject and how sending went.
 *
 * @property int $id
 * @property CarbonImmutable $sends_on
 * @property IssueStatus $status
 * @property string|null $subject_override `{area}` becomes the reader's home area
 * @property string|null $note_html the note for everyone, purified
 * @property int|null $note_media_id
 * @property CarbonImmutable|null $built_at
 * @property CarbonImmutable|null $send_started_at
 * @property CarbonImmutable|null $sent_at
 * @property bool $sent_without_preview
 * @property string|null $skip_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, NewsletterIssueArea> $areas
 * @property-read Media|null $noteMedia
 * @property-read Collection<int, NewsletterDelivery> $deliveries
 * @property-read int|null $sent_count from NewsletterIssueRepository::listQuery()
 * @property-read int|null $opened_count
 * @property-read int|null $clicked_count
 * @property-read int|null $unsubscribed_count
 * @property-read int|null $bounced_count
 */
#[Fillable(['sends_on', 'status', 'subject_override', 'note_html', 'note_media_id', 'built_at', 'send_started_at', 'sent_at', 'sent_without_preview', 'skip_reason'])]
final class NewsletterIssue extends Model
{
    /** @use HasFactory<NewsletterIssueFactory> */
    use HasFactory;

    /**
     * @return HasMany<NewsletterIssueArea, $this>
     */
    public function areas(): HasMany
    {
        return $this->hasMany(NewsletterIssueArea::class);
    }

    /**
     * @return HasMany<NewsletterDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NewsletterDelivery::class);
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
            'sends_on' => 'immutable_date',
            'status' => IssueStatus::class,
            'built_at' => 'immutable_datetime',
            'send_started_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'sent_without_preview' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
