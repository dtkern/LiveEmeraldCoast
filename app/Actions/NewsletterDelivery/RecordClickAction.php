<?php

declare(strict_types=1);

namespace App\Actions\NewsletterDelivery;

use App\Repositories\NewsletterDeliveryRepository;

/**
 * Records a click on a link in an issue. A token whose delivery is gone
 * (the subscriber was deleted) records nothing; the reader still gets where
 * the link goes. The same link of the same delivery counts once a minute, so
 * a link scanner or a replayed link doesn't fill the table.
 */
final readonly class RecordClickAction
{
    public function __construct(private NewsletterDeliveryRepository $deliveries) {}

    public function execute(string $token, string $key, string $url, ?int $houseAdId): void
    {
        $delivery = $this->deliveries->findByToken($token);

        if ($delivery !== null && ! $this->deliveries->clickedSince($delivery, $key, now()->subMinute())) {
            $this->deliveries->recordClick($delivery, $key, $url, $houseAdId);
        }
    }
}
