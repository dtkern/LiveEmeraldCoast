<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Enums\SubscriberStatus;
use App\Enums\SuppressionReason;
use App\Models\Subscriber;
use App\Repositories\SubscriberRepository;

/**
 * Stops mailing an address SES reported as dead or complaining. A second
 * run keeps the first time and reason.
 */
final readonly class SuppressSubscriberAction
{
    public function __construct(private SubscriberRepository $subscribers) {}

    public function execute(Subscriber $subscriber, SuppressionReason $reason): Subscriber
    {
        if ($subscriber->status === SubscriberStatus::Suppressed) {
            return $subscriber;
        }

        return $this->subscribers->update($subscriber, [
            'status' => SubscriberStatus::Suppressed,
            'suppressed_at' => now(),
            'suppressed_reason' => $reason,
        ]);
    }
}
