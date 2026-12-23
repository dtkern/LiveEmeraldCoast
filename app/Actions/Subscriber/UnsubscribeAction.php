<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Repositories\SubscriberRepository;

/**
 * Takes an address off the newsletter. A second run keeps the first time.
 */
final readonly class UnsubscribeAction
{
    public function __construct(private SubscriberRepository $subscribers) {}

    public function execute(Subscriber $subscriber): Subscriber
    {
        if ($subscriber->status === SubscriberStatus::Unsubscribed) {
            return $subscriber;
        }

        return $this->subscribers->update($subscriber, [
            'status' => SubscriberStatus::Unsubscribed,
            'unsubscribed_at' => now(),
        ]);
    }
}
