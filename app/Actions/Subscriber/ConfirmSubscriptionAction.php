<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Repositories\SubscriberRepository;

/**
 * Subscribes the address that followed its confirmation link. A second run
 * changes nothing (the first confirmation time stays).
 */
final readonly class ConfirmSubscriptionAction
{
    public function __construct(private SubscriberRepository $subscribers) {}

    public function execute(Subscriber $subscriber): Subscriber
    {
        if ($subscriber->status === SubscriberStatus::Confirmed) {
            return $subscriber;
        }

        return $this->subscribers->update($subscriber, [
            'status' => SubscriberStatus::Confirmed,
            'confirmed_at' => now(),
            'unsubscribed_at' => null,
        ]);
    }
}
