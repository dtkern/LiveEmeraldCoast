<?php

declare(strict_types=1);

namespace App\Actions\NewsletterDelivery;

use App\Repositories\NewsletterDeliveryRepository;

/**
 * Notes that an issue was opened (its picture loaded). Only the first open
 * counts; an unknown token records nothing.
 */
final readonly class RecordOpenAction
{
    public function __construct(private NewsletterDeliveryRepository $deliveries) {}

    public function execute(string $token): void
    {
        $delivery = $this->deliveries->findByToken($token);

        if ($delivery !== null) {
            $this->deliveries->markOpened($delivery);
        }
    }
}
