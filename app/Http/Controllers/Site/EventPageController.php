<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Enums\EventOrigin;
use App\Enums\EventStatus;
use App\Enums\ReviewStatus;
use App\Repositories\AreaRepository;
use App\Repositories\EventRepository;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\EventTimes;
use App\Support\SafeLink;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * An event page. An unknown, hidden, missing or unapproved event is a 404;
 * a duplicate moves (301) to its canonical event. Ended, canceled and
 * postponed events still answer, with a notice, hidden from search.
 */
final readonly class EventPageController
{
    public function __construct(
        private EventRepository $events,
        private AreaRepository $areas,
        private SeoMetaBuilder $seo,
    ) {}

    public function __invoke(string $slug): View|RedirectResponse
    {
        $event = $this->events->findBySlug($slug);

        abort_if(
            $event === null || ! $event->is_visible || $event->missing_since !== null || $event->review_status !== ReviewStatus::Approved,
            404,
        );

        if ($event->duplicateOf !== null) {
            return redirect()->route('events.show', $event->duplicateOf->slug, 301);
        }

        $event->load(['town', 'image', 'submittedBy']);
        $origin = EventOrigin::of($event);
        $link = SafeLink::web($event->url);
        $ended = $event->ends_at->isPast();
        $description = trim((string) $event->description);

        return view('site.events.show', [
            'event' => $event,
            'when' => EventTimes::label($event),
            'ended' => $ended,
            'endedArea' => $ended ? $this->areas->firstOfTown($event->town_id) : null,
            'notice' => match ($event->status) {
                EventStatus::Canceled => 'This event was canceled.',
                EventStatus::Postponed => 'This event was postponed. Check with the organizer for the new date.',
                EventStatus::Scheduled => null,
            },
            'paragraphs' => $description === '' ? [] : preg_split('/\R[ \t]*\R\s*/u', $description),
            'link' => $link,
            'linkRel' => match ($origin) {
                EventOrigin::Member => 'nofollow ugc noopener',
                EventOrigin::Imported => 'nofollow noopener',
                EventOrigin::Owner => SafeLink::rel($link, false),
            },
            'sourceImage' => $event->image === null ? SafeLink::web($event->image_url) : null,
            'credit' => match ($origin) {
                EventOrigin::Imported => $event->import_source === null ? null : 'Source: '.$event->import_source->credit(),
                EventOrigin::Member => $event->submittedBy === null ? null : 'Shared by '.$event->submittedBy->name,
                EventOrigin::Owner => null,
            },
            'seo' => $this->seo->forEvent($event),
        ]);
    }
}
