<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Models\Event;
use App\Repositories\EventRepository;

/**
 * Hands an imported event back to its import: the next run overwrites the
 * owner's changes again.
 */
final readonly class UnlockEventAction
{
    public function __construct(private EventRepository $events) {}

    public function execute(Event $event): Event
    {
        return $this->events->update($event, ['locked_fields' => null]);
    }
}
