<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Enums\ReviewStatus;
use App\Models\Event;
use App\Notifications\SubmissionReviewed;
use App\Repositories\EventRepository;
use Illuminate\Support\Facades\Validator;

/**
 * The owner does not approve an event, with an optional note the member
 * reads in the mail and in their list; the member may change it and send
 * it again.
 */
final readonly class RejectEventAction
{
    public const int NOTE_MAX = 500;

    public function __construct(private EventRepository $events) {}

    public function execute(Event $event, ?string $note): Event
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:'.self::NOTE_MAX]])->validate();

        $event = $this->events->update($event, [
            'review_status' => ReviewStatus::Rejected,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);

        $event->submittedBy?->notify(new SubmissionReviewed('event', $event->title, false, $note, null));

        return $event;
    }
}
