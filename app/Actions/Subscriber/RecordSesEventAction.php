<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Enums\DeliveryStatus;
use App\Enums\SuppressionReason;
use App\Models\NewsletterDelivery;
use App\Repositories\NewsletterDeliveryRepository;
use App\Repositories\SubscriberRepository;

/**
 * Applies one SES event (from SNS) to the delivery its `delivery` tag names:
 *
 * - Delivery: delivered, and the reader's soft-bounce count starts over.
 *   A delivery that bounced or drew a complaint keeps that status.
 * - Bounce, Permanent: bounced, and the reader is suppressed.
 * - Bounce, Transient or Undetermined: soft-bounced, counted once per
 *   delivery; the third in a row suppresses the reader.
 * - Complaint: complained, and the reader is suppressed.
 *
 * Nothing ever lifts a suppression here. An unknown token changes nothing.
 */
final readonly class RecordSesEventAction
{
    public const int SOFT_BOUNCE_LIMIT = 3;

    public function __construct(
        private NewsletterDeliveryRepository $deliveries,
        private SubscriberRepository $subscribers,
        private SuppressSubscriberAction $suppress,
    ) {}

    /**
     * @param  array<mixed>  $event
     */
    public function execute(array $event): void
    {
        $token = $event['mail']['tags']['delivery'][0] ?? null;
        $delivery = is_string($token) ? $this->deliveries->findByToken($token) : null;

        if ($delivery === null) {
            return;
        }

        match ($event['eventType'] ?? $event['notificationType'] ?? null) {
            'Delivery' => $this->delivered($delivery),
            'Bounce' => ($event['bounce']['bounceType'] ?? null) === 'Permanent' ? $this->hardBounced($delivery) : $this->softBounced($delivery),
            'Complaint' => $this->complained($delivery),
            default => null,
        };
    }

    private function delivered(NewsletterDelivery $delivery): void
    {
        if (in_array($delivery->status, [DeliveryStatus::Bounced, DeliveryStatus::Complained], true)) {
            return;
        }

        $this->deliveries->update($delivery, ['status' => DeliveryStatus::Delivered, 'delivered_at' => $delivery->delivered_at ?? now()]);
        $this->subscribers->update($delivery->subscriber, ['soft_bounce_count' => 0]);
    }

    private function hardBounced(NewsletterDelivery $delivery): void
    {
        if ($delivery->status !== DeliveryStatus::Complained) {
            $this->deliveries->update($delivery, ['status' => DeliveryStatus::Bounced, 'bounced_at' => now()]);
        }

        $this->suppress->execute($delivery->subscriber, SuppressionReason::HardBounce);
    }

    private function softBounced(NewsletterDelivery $delivery): void
    {
        if (in_array($delivery->status, [DeliveryStatus::SoftBounced, DeliveryStatus::Bounced, DeliveryStatus::Complained], true)) {
            return;
        }

        $this->deliveries->update($delivery, ['status' => DeliveryStatus::SoftBounced, 'bounced_at' => now()]);
        $subscriber = $this->subscribers->update($delivery->subscriber, ['soft_bounce_count' => $delivery->subscriber->soft_bounce_count + 1]);

        if ($subscriber->soft_bounce_count >= self::SOFT_BOUNCE_LIMIT) {
            $this->suppress->execute($subscriber, SuppressionReason::SoftBounces);
        }
    }

    private function complained(NewsletterDelivery $delivery): void
    {
        $this->deliveries->update($delivery, ['status' => DeliveryStatus::Complained, 'complained_at' => now()]);
        $this->suppress->execute($delivery->subscriber, SuppressionReason::Complaint);
    }
}
