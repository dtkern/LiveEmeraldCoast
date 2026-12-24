<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Enums\SubscriberStatus;
use App\Models\NewsletterDelivery;
use App\Models\Subscriber;
use App\Repositories\NewsletterDeliveryRepository;
use App\Repositories\SubscriberRepository;

/**
 * Takes an address off the newsletter. A second run keeps the first time.
 * Given the issue it came from (its delivery), that issue counts the
 * unsubscribe, once.
 */
final readonly class UnsubscribeAction
{
    public function __construct(
        private SubscriberRepository $subscribers,
        private NewsletterDeliveryRepository $deliveries,
    ) {}

    public function execute(Subscriber $subscriber, ?NewsletterDelivery $from = null): Subscriber
    {
        if ($from !== null && $from->subscriber_id === $subscriber->id && $from->unsubscribed_at === null && $subscriber->status !== SubscriberStatus::Unsubscribed) {
            $this->deliveries->update($from, ['unsubscribed_at' => now()]);
        }

        if ($subscriber->status === SubscriberStatus::Unsubscribed) {
            return $subscriber;
        }

        return $this->subscribers->update($subscriber, [
            'status' => SubscriberStatus::Unsubscribed,
            'unsubscribed_at' => now(),
        ]);
    }
}
