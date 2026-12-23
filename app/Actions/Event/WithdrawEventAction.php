<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Enums\ReviewStatus;
use App\Models\Event;
use App\Models\User;
use App\Repositories\EventRepository;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A member takes back their own event while it waits for review: it is deleted.
 */
final readonly class WithdrawEventAction
{
    public function __construct(private EventRepository $events) {}

    public function execute(User $member, Event $event): void
    {
        if ($event->submitted_by_id !== $member->id || $event->review_status !== ReviewStatus::Pending) {
            throw new AuthorizationException('Only your own event that waits for review can be withdrawn.');
        }

        $this->events->delete($event);
    }
}
