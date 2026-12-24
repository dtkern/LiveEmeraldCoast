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
use App\Support\EventSlug;
use App\Support\MemberEventInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A member shares an event: checked (MemberEventInput), at most
 * `daily_event_limit` a day, with an optional photo credited to the
 * member. It waits for the owner's review unless the member is trusted,
 * in which case it is live at once and the duplicate check runs.
 */
final readonly class SubmitEventAction
{
    /**
     * Each stored submission also counts in the rate limiter for a day, so
     * a withdrawn event (deleted) still counts toward the daily limit; a
     * refused one does not.
     */
    public const string LIMITER_PREFIX = 'submit-event:';

    private const int DAY_SECONDS = 86400;

    public function __construct(
        private EventRepository $events,
        private MediaUploader $uploader,
        private MarkDuplicateEventsAction $markDuplicates,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  string|null  $photo  the photo's bytes
     */
    public function execute(User $member, array $data, ?string $photo): Event
    {
        $limit = (int) config('lec.events.members.daily_event_limit');
        $limiterKey = self::LIMITER_PREFIX.$member->id;

        if ($this->events->submittedSinceCount($member->id, now()->toImmutable()->subDay()) >= $limit || RateLimiter::tooManyAttempts($limiterKey, $limit)) {
            throw ValidationException::withMessages(['title' => "You can share up to {$limit} events a day. Please try again tomorrow."]);
        }

        $attributes = MemberEventInput::attributes($data);
        $image = $photo === null ? null : $this->uploader->store($photo, MediaSource::Member, alt: (string) $attributes['title'], credit: $member->name, field: 'photo');
        /** @var CarbonImmutable $startsAt */
        $startsAt = $attributes['starts_at'];

        $event = DB::transaction(fn (): Event => $this->events->create([
            ...$attributes,
            'slug' => EventSlug::for((string) $attributes['title'], $startsAt),
            'image_media_id' => $image?->id,
            'submitted_by_id' => $member->id,
            'review_status' => $member->is_trusted ? ReviewStatus::Approved : ReviewStatus::Pending,
            'reviewed_at' => $member->is_trusted ? now() : null,
        ]));

        RateLimiter::hit($limiterKey, self::DAY_SECONDS);

        if ($member->is_trusted) {
            $this->markDuplicates->execute();
            SiteContentChanged::dispatch();
        }

        return $event;
    }
}
