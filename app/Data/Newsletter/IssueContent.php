<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

use App\Models\Area;

/**
 * Everything one subscriber's email shows, put together at send time from
 * their areas' picks. Empty parts render nothing.
 */
final readonly class IssueContent
{
    /**
     * @param  list<Area>  $extras
     * @param  array<string, list<EventRow>>  $events  rows by day key (friday, saturday, sunday, next_week), days without rows left out
     * @param  list<PlaceCard>  $places
     * @param  list<OutlookDay>  $outlook
     * @param  list<ExtraBlock>  $extraBlocks
     */
    public function __construct(
        public Area $home,
        public array $extras,
        public string $editionDate,
        public ?string $noteForAll,
        public ?string $noteForAllImage,
        public ?string $homeNote,
        public ?string $homeNoteImage,
        public ?AdCard $homeAd,
        public array $events,
        public int $totalEvents,
        public string $eventsUrl,
        public array $places,
        public ?ActivityCard $activity,
        public array $outlook,
        public array $extraBlocks,
    ) {}

    /**
     * Every event row, in reading order.
     *
     * @return list<EventRow>
     */
    public function rows(): array
    {
        return array_merge([], ...array_values($this->events));
    }

    /**
     * Whether some events were left out of the email (shown on the site).
     */
    public function hasMoreEvents(): bool
    {
        return $this->totalEvents > count($this->rows());
    }
}
