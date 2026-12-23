<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Enums\MediaSource;
use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Models\Event;
use App\Models\User;
use App\Repositories\EventRepository;
use App\Services\Media\MediaUploader;
use App\Support\MemberEventInput;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A member's changes to their own event while it waits or was not
 * approved: it goes back to review (live at once for a trusted member)
 * and the editor's note is cleared. Its address never changes.
 */
final readonly class UpdateSubmittedEventAction
{
    public function __construct(
        private EventRepository $events,
        private MediaUploader $uploader,
        private MarkDuplicateEventsAction $markDuplicates,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  string|null  $photo  a new photo's bytes
     */
    public function execute(User $member, Event $event, array $data, ?string $photo): Event
    {
        if ($event->submitted_by_id !== $member->id || ! in_array($event->review_status, [ReviewStatus::Pending, ReviewStatus::Rejected], true)) {
            throw new AuthorizationException('Only your own event that waits for review or was not approved can be changed.');
        }

        $attributes = MemberEventInput::attributes($data);
        $image = $photo === null ? null : $this->uploader->store($photo, MediaSource::Member, alt: (string) $attributes['title'], credit: $member->name, field: 'photo');

        $event = $this->events->update($event, [
            ...$attributes,
            ...($image === null ? [] : ['image_media_id' => $image->id]),
            'review_status' => $member->is_trusted ? ReviewStatus::Approved : ReviewStatus::Pending,
            'reviewed_at' => $member->is_trusted ? now() : null,
            'review_note' => null,
        ]);

        if ($member->is_trusted) {
            $this->markDuplicates->execute();
            SiteContentChanged::dispatch();
        }

        return $event;
    }
}
