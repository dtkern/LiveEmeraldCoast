<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeliveryStatus;
use Carbon\CarbonImmutable;
use Database\Factories\NewsletterDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One subscriber's copy of one issue. Written before the email goes out,
 * so sending twice never mails twice; its random token ties opens, clicks
 * and SES reports back to it.
 *
 * @property int $id
 * @property int $newsletter_issue_id
 * @property int $subscriber_id
 * @property string $token
 * @property int $home_area_id the subscriber's home area when it was sent
 * @property array<int, int> $extra_area_ids the extra areas when it was sent
 * @property DeliveryStatus $status
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $opened_at the first open only
 * @property CarbonImmutable|null $bounced_at
 * @property CarbonImmutable|null $complained_at
 * @property CarbonImmutable|null $unsubscribed_at when the subscriber left through this issue
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read NewsletterIssue $issue
 * @property-read Subscriber $subscriber
 * @property-read Collection<int, NewsletterClick> $clicks
 */
#[Fillable(['newsletter_issue_id', 'subscriber_id', 'token', 'home_area_id', 'extra_area_ids', 'status', 'sent_at', 'delivered_at', 'opened_at', 'bounced_at', 'complained_at', 'unsubscribed_at'])]
final class NewsletterDelivery extends Model
{
    /** @use HasFactory<NewsletterDeliveryFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<NewsletterIssue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(NewsletterIssue::class, 'newsletter_issue_id');
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return HasMany<NewsletterClick, $this>
     */
    public function clicks(): HasMany
    {
        return $this->hasMany(NewsletterClick::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'home_area_id' => 'integer',
            'extra_area_ids' => 'array',
            'status' => DeliveryStatus::class,
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'bounced_at' => 'immutable_datetime',
            'complained_at' => 'immutable_datetime',
            'unsubscribed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
