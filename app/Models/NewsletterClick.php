<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\NewsletterClickFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One click on a link in an issue: which delivery, which link (`event:12`,
 * `see-all`, `ad:3`, …), where it went and, for an own ad, which one.
 *
 * @property int $id
 * @property int $newsletter_delivery_id
 * @property string $link_key
 * @property string $url
 * @property int|null $house_ad_id
 * @property CarbonImmutable $clicked_at
 * @property-read NewsletterDelivery $delivery
 */
#[Fillable(['newsletter_delivery_id', 'link_key', 'url', 'house_ad_id', 'clicked_at'])]
final class NewsletterClick extends Model
{
    /** @use HasFactory<NewsletterClickFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<NewsletterDelivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(NewsletterDelivery::class, 'newsletter_delivery_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'clicked_at' => 'immutable_datetime',
        ];
    }
}
