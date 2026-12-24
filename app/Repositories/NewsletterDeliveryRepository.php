<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Data\Newsletter\IssueStats;
use App\Enums\DeliveryStatus;
use App\Models\HouseAd;
use App\Models\NewsletterClick;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use Illuminate\Support\Facades\DB;

final class NewsletterDeliveryRepository
{
    public function findByToken(string $token): ?NewsletterDelivery
    {
        return NewsletterDelivery::query()->where('token', $token)->first();
    }

    public function forIssueAndSubscriber(int $issueId, int $subscriberId): ?NewsletterDelivery
    {
        return NewsletterDelivery::query()
            ->where('newsletter_issue_id', $issueId)
            ->where('subscriber_id', $subscriberId)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): NewsletterDelivery
    {
        return NewsletterDelivery::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(NewsletterDelivery $delivery, array $attributes): NewsletterDelivery
    {
        $delivery->update($attributes);

        return $delivery;
    }

    /**
     * Sets the first open; a later open changes nothing.
     */
    public function delete(NewsletterDelivery $delivery): void
    {
        $delivery->delete();
    }

    public function markOpened(NewsletterDelivery $delivery): void
    {
        NewsletterDelivery::query()
            ->whereKey($delivery->id)
            ->whereNull('opened_at')
            ->update(['opened_at' => now()]);
    }

    /**
     * Whether this delivery's link was clicked after the given moment.
     */
    public function clickedSince(NewsletterDelivery $delivery, string $key, \DateTimeInterface $since): bool
    {
        return NewsletterClick::query()
            ->where('newsletter_delivery_id', $delivery->id)
            ->where('link_key', mb_substr($key, 0, 64))
            ->where('clicked_at', '>', $since)
            ->exists();
    }

    /**
     * Records a click. An ad that has since been deleted is recorded as no ad.
     */
    public function recordClick(NewsletterDelivery $delivery, string $key, string $url, ?int $houseAdId): NewsletterClick
    {
        if ($houseAdId !== null && ! HouseAd::query()->whereKey($houseAdId)->exists()) {
            $houseAdId = null;
        }

        return NewsletterClick::query()->create([
            'newsletter_delivery_id' => $delivery->id,
            'link_key' => mb_substr($key, 0, 64),
            'url' => mb_substr($url, 0, 2048),
            'house_ad_id' => $houseAdId,
            'clicked_at' => now(),
        ]);
    }

    /**
     * Whether the issue went to someone and SES has reported neither a
     * delivery nor a bounce for any of it.
     */
    public function isUnreported(NewsletterIssue $issue): bool
    {
        $deliveries = NewsletterDelivery::query()->where('newsletter_issue_id', $issue->id);

        return (clone $deliveries)->whereNotNull('sent_at')->exists()
            && ! (clone $deliveries)->where(fn ($query) => $query->whereNotNull('delivered_at')->orWhereNotNull('bounced_at'))->exists();
    }

    public function stats(NewsletterIssue $issue): IssueStats
    {
        $counts = NewsletterDelivery::query()
            ->where('newsletter_issue_id', $issue->id)
            ->selectRaw('COUNT(sent_at) AS sent, COUNT(delivered_at) AS delivered, COUNT(opened_at) AS opened, COUNT(unsubscribed_at) AS unsubscribed')
            ->selectRaw('SUM(status = ?) AS bounced, SUM(status = ?) AS complained', [DeliveryStatus::Bounced->value, DeliveryStatus::Complained->value])
            ->toBase()
            ->first();

        $clicks = NewsletterClick::query()
            ->join('newsletter_deliveries', 'newsletter_deliveries.id', '=', 'newsletter_clicks.newsletter_delivery_id')
            ->where('newsletter_deliveries.newsletter_issue_id', $issue->id);

        $topLinks = (clone $clicks)
            ->select('newsletter_clicks.link_key', 'newsletter_clicks.url', DB::raw('COUNT(*) AS clicks'))
            ->groupBy('newsletter_clicks.link_key', 'newsletter_clicks.url')
            ->orderByDesc('clicks')
            ->orderBy('newsletter_clicks.link_key')
            ->limit(10)
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['key' => (string) $row->link_key, 'url' => (string) $row->url, 'clicks' => (int) $row->clicks])
            ->values()
            ->all();

        return new IssueStats(
            sent: (int) ($counts->sent ?? 0),
            delivered: (int) ($counts->delivered ?? 0),
            opened: (int) ($counts->opened ?? 0),
            clicked: (int) $clicks->distinct()->count('newsletter_clicks.newsletter_delivery_id'),
            unsubscribed: (int) ($counts->unsubscribed ?? 0),
            bounced: (int) ($counts->bounced ?? 0),
            complained: (int) ($counts->complained ?? 0),
            topLinks: $topLinks,
        );
    }
}
