<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Enums\EventOrigin;
use App\Enums\ImportSource;
use App\Events\SiteContentChanged;
use App\Models\Event;
use App\Repositories\EventRepository;
use App\Services\Events\EventMatcher;

/**
 * Folds the listings of one event into a single canonical record (spec
 * 6.2). Upcoming, visible, approved events still in their source are
 * grouped per coast start date: matching pairs (EventMatcher) join one
 * group. The best-ranked member of a group is canonical (the owner's, then
 * a member's, then Ticketmaster's, then a calendar feed's; the lowest id
 * among equals); every other member becomes its duplicate, and an event in
 * no group is no one's duplicate. An event whose "Duplicate of" the owner
 * set keeps it, and is never made canonical while it is locked as a
 * duplicate. Returns how many of the compared events are duplicates;
 * running it twice gives the same state.
 */
final readonly class MarkDuplicateEventsAction
{
    public function __construct(
        private EventRepository $events,
        private EventMatcher $matcher,
    ) {}

    public function execute(): int
    {
        $candidates = $this->events->duplicateCandidates();
        $changed = false;

        foreach ($candidates->groupBy(fn (Event $event): string => EventMatcher::startDate($event)) as $day) {
            /** @var list<Event> $events */
            $events = $day->values()->all();

            foreach ($this->targets($events) as $index => $target) {
                $event = $events[$index];

                if (self::isLocked($event) || $event->duplicate_of_id === $target) {
                    continue;
                }

                $this->events->update($event, ['duplicate_of_id' => $target]);
                $changed = true;
            }
        }

        if ($changed) {
            SiteContentChanged::dispatch();
        }

        return $candidates->whereNotNull('duplicate_of_id')->count();
    }

    /**
     * What each event of one day should be a duplicate of (null: none).
     *
     * @param  list<Event>  $events
     * @return array<int, int|null> index => canonical id
     */
    private function targets(array $events): array
    {
        $parent = array_keys($events);
        $find = function (int $i) use (&$parent): int {
            while ($parent[$i] !== $i) {
                $parent[$i] = $parent[$parent[$i]];
                $i = $parent[$i];
            }

            return $i;
        };

        $count = count($events);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                if ($this->matcher->isSameEvent($events[$i], $events[$j])) {
                    $parent[$find($j)] = $find($i);
                }
            }
        }

        /** @var array<int, list<int>> $groups */
        $groups = [];

        foreach (array_keys($events) as $i) {
            $groups[$find($i)][] = $i;
        }

        $targets = array_fill_keys(array_keys($events), null);

        foreach ($groups as $members) {
            if (count($members) < 2) {
                continue;
            }

            $canonical = $this->canonicalOf($events, $members);

            if ($canonical === null) {
                continue;
            }

            foreach ($members as $i) {
                $targets[$i] = $events[$i]->id === $canonical->id ? null : $canonical->id;
            }
        }

        return $targets;
    }

    /**
     * @param  list<Event>  $events
     * @param  list<int>  $members
     */
    private function canonicalOf(array $events, array $members): ?Event
    {
        $best = null;

        foreach ($members as $i) {
            $event = $events[$i];

            if (self::isLocked($event) && $event->duplicate_of_id !== null) {
                continue;
            }

            if ($best === null || self::rank($event) > self::rank($best) || (self::rank($event) === self::rank($best) && $event->id < $best->id)) {
                $best = $event;
            }
        }

        return $best;
    }

    private static function rank(Event $event): int
    {
        return match (EventOrigin::of($event)) {
            EventOrigin::Owner => 4,
            EventOrigin::Member => 3,
            EventOrigin::Imported => $event->import_source === ImportSource::Ticketmaster ? 2 : 1,
        };
    }

    private static function isLocked(Event $event): bool
    {
        return in_array('duplicate_of_id', $event->locked_fields ?? [], true);
    }
}
