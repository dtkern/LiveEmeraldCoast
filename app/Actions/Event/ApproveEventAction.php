<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Models\Event;
use App\Notifications\SubmissionReviewed;
use App\Repositories\EventRepository;

/**
 * The owner approves an event: it goes live, the duplicate check runs and
 * the member who shared it hears so, with a link to its page.
 */
final readonly class ApproveEventAction
{
    public function __construct(
        private EventRepository $events,
        private MarkDuplicateEventsAction $markDuplicates,
    ) {}

    public function execute(Event $event): Event
    {
        $event = $this->events->update($event, [
            'review_status' => ReviewStatus::Approved,
            'reviewed_at' => now(),
            'review_note' => null,
        ]);

        $this->markDuplicates->execute();
        SiteContentChanged::dispatch();

        $event->submittedBy?->notify(new SubmissionReviewed('event', $event->title, true, null, route('events.show', $event->slug)));

        return $event;
    }
}
