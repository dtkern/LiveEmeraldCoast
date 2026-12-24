<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Data\Newsletter\ActivityCard;
use App\Data\Newsletter\AdCard;
use App\Data\Newsletter\EventRow;
use App\Data\Newsletter\ExtraBlock;
use App\Data\Newsletter\IssueContent;
use App\Data\Newsletter\PlaceCard;
use App\Models\Activity;
use App\Models\Area;
use App\Models\Event;
use App\Models\Media;
use App\Models\NewsletterIssue;
use App\Models\NewsletterIssueArea;
use App\Models\Place;
use App\Repositories\ActivityRepository;
use App\Repositories\EventRepository;
use App\Repositories\HouseAdRepository;
use App\Repositories\NewsletterIssueRepository;
use App\Repositories\PlaceRepository;
use Carbon\CarbonImmutable;

/**
 * One subscriber's email from their areas' picks, at send (or preview)
 * time: events of the home area and the extras merged and shown once,
 * each reloaded through the listing rules so anything hidden, cancelled
 * or over since the build is left out and nothing new comes in; places,
 * activity and the home sponsored card from the home area; one extras
 * block per extra area with a note or an ad; the weekend outlook read now.
 */
final readonly class IssueComposer
{
    public const int THUMB_ROWS = 10;

    public const int LINE_ROWS = 15;

    public function __construct(
        private NewsletterIssueRepository $issues,
        private EventRepository $events,
        private PlaceRepository $places,
        private ActivityRepository $activities,
        private HouseAdRepository $ads,
        private WeekendOutlook $outlook,
        private EmailImages $images,
    ) {}

    /**
     * @param  list<Area>  $extras
     */
    public function compose(NewsletterIssue $issue, Area $home, array $extras): IssueContent
    {
        $week = NewsletterWeek::forDate($issue->sends_on);
        $extras = array_values(array_filter($extras, fn (Area $area): bool => $area->id !== $home->id));
        $rows = [];

        foreach ([$home, ...$extras] as $area) {
            $rows[$area->id] = $this->issues->areaRow($issue, $area->id);
        }

        $homeRow = $rows[$home->id];
        $eventIds = array_values(array_unique(array_merge([], ...array_map(
            fn (?NewsletterIssueArea $row): array => $row?->eventIds() ?? [],
            array_values($rows),
        ))));
        $events = $this->events->listedByIds($eventIds);
        [$grouped, $total] = $this->eventRows($events->all(), $week);

        return new IssueContent(
            home: $home,
            extras: $extras,
            editionDate: $week->sendsOn()->format('l, F j'),
            noteForAll: self::filled($issue->note_html),
            noteForAllImage: $this->picture($issue->noteMedia, EmailImages::WIDE),
            homeNote: self::filled($homeRow?->note_html),
            homeNoteImage: $this->picture($homeRow?->noteMedia, EmailImages::WIDE),
            homeAd: $this->ad($homeRow?->home_ad_id, $week),
            events: $grouped,
            totalEvents: $total,
            eventsUrl: route('events.index', ['area' => $home->slug]),
            places: array_map(fn (Place $place): PlaceCard => $this->placeCard($place), $this->places->listedByIdsInOrder($homeRow?->placeIds() ?? [])),
            activity: $this->activityCard($homeRow?->activity_id),
            outlook: $this->outlook->forArea($home, $week),
            extraBlocks: $this->extraBlocks($extras, $rows, $week),
        );
    }

    /**
     * @param  list<Event>  $events
     * @return array{0: array<string, list<EventRow>>, 1: int}
     */
    private function eventRows(array $events, NewsletterWeek $week): array
    {
        $days = $week->days();
        $grouped = [];
        $shown = 0;

        foreach ($events as $event) {
            $day = self::firstDay($event, $days);

            if ($day === null) {
                continue;
            }

            if ($shown < self::THUMB_ROWS + self::LINE_ROWS) {
                $grouped[$day][] = $this->eventRow($event, $day, $days, $shown < self::THUMB_ROWS);
            }

            $shown++;
        }

        return [array_intersect_key(array_replace(array_fill_keys(array_keys($days), []), $grouped), $grouped), $shown];
    }

    /**
     * @param  array<string, array{0: CarbonImmutable, 1: CarbonImmutable}>  $days
     */
    private static function firstDay(Event $event, array $days): ?string
    {
        foreach ($days as $key => [$start, $end]) {
            if ($event->starts_at->lt($end) && $event->ends_at->gt($start)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @param  array<string, array{0: CarbonImmutable, 1: CarbonImmutable}>  $days
     */
    private function eventRow(Event $event, string $day, array $days, bool $withThumb): EventRow
    {
        $zone = (string) config('lec.display_timezone');
        [$dayStart] = $days[$day];
        $tileDate = $event->starts_at->gt($dayStart) ? $event->starts_at->setTimezone($zone) : $dayStart->setTimezone($zone);

        return new EventRow(
            id: $event->id,
            title: $event->title,
            url: route('events.show', $event->slug),
            day: $day,
            timeLabel: self::timeLabel($event, $day, $days, $zone),
            townName: $event->town->name,
            imageUrl: $withThumb ? $this->eventPicture($event) : null,
            withThumb: $withThumb,
            tileWeekday: $tileDate->format('D'),
            tileDay: $tileDate->format('j'),
        );
    }

    /**
     * "All weekend" for an event on from Friday (or before) into Sunday;
     * else its start ("All day" for an all-day event) when it starts that
     * day; else "Ongoing". Next week's starts carry their weekday.
     *
     * @param  array<string, array{0: CarbonImmutable, 1: CarbonImmutable}>  $days
     */
    private static function timeLabel(Event $event, string $day, array $days, string $zone): string
    {
        [$start, $end] = $days[$day];

        if ($day === 'friday' && $event->ends_at->gt($days['sunday'][0])) {
            return 'All weekend';
        }

        if ($event->starts_at->gte($start) && $event->starts_at->lt($end)) {
            if ($event->is_all_day) {
                return $day === 'next_week' ? $event->starts_at->setTimezone($zone)->format('D').' all day' : 'All day';
            }

            return $event->starts_at->setTimezone($zone)->format($day === 'next_week' ? 'D g:i a' : 'g:i a');
        }

        return 'Ongoing';
    }

    private function eventPicture(Event $event): ?string
    {
        return $this->picture($event->image, EmailImages::THUMB)
            ?? $this->images->forUrl($event->image_url)
            ?? $this->picture($event->town->mainPhoto, EmailImages::THUMB);
    }

    private function placeCard(Place $place): PlaceCard
    {
        return new PlaceCard(
            id: $place->id,
            name: $place->name,
            kindLabel: $place->kind->label(),
            townName: $place->town->name,
            url: route('places.show', $place->slug),
            imageUrl: $this->picture($place->mainPhoto, EmailImages::CARD),
        );
    }

    private function activityCard(?int $id): ?ActivityCard
    {
        $activity = $id === null ? null : $this->activities->findListed($id);

        if (! $activity instanceof Activity) {
            return null;
        }

        return new ActivityCard(
            id: $activity->id,
            title: $activity->title,
            url: route('activities.show', $activity->slug),
            details: self::activityDetails($activity),
            townName: $activity->town->name,
            imageUrl: $this->images->forUrl($activity->image_url),
        );
    }

    private static function activityDetails(Activity $activity): string
    {
        $parts = [];
        $minutes = $activity->duration_minutes;

        if ($minutes !== null && $minutes > 0) {
            $hours = intdiv($minutes, 60);
            $rest = $minutes % 60;
            $parts[] = match (true) {
                $hours === 0 => "{$rest} min",
                $rest === 0 => $hours === 1 ? '1 hour' : "{$hours} hours",
                default => ($hours === 1 ? '1 hour' : "{$hours} hours")." {$rest} min",
            };
        }

        if ($activity->price_from !== null && (float) $activity->price_from > 0) {
            $price = (float) $activity->price_from;
            $parts[] = 'from '.($activity->currency === 'USD' ? '$' : $activity->currency.' ').(fmod($price, 1.0) === 0.0 ? number_format($price) : number_format($price, 2));
        }

        return implode(' · ', $parts);
    }

    private function ad(?int $id, NewsletterWeek $week): ?AdCard
    {
        $ad = $id === null ? null : $this->ads->findShowable($id, $week->sendsOn());

        return $ad === null ? null : new AdCard(
            houseAdId: $ad->id,
            headline: $ad->headline,
            body: $ad->body,
            buttonLabel: $ad->button_label,
            url: $ad->url,
            imageUrl: $this->picture($ad->media, EmailImages::WIDE),
        );
    }

    /**
     * @param  list<Area>  $extras
     * @param  array<int, NewsletterIssueArea|null>  $rows
     * @return list<ExtraBlock>
     */
    private function extraBlocks(array $extras, array $rows, NewsletterWeek $week): array
    {
        $blocks = [];

        foreach ($extras as $area) {
            $row = $rows[$area->id] ?? null;
            $note = self::filled($row?->note_html);
            $ad = $this->ad($row?->extra_ad_id, $week);

            if ($note !== null || $ad !== null) {
                $blocks[] = new ExtraBlock($area->id, $area->name, $note, $this->picture($row?->noteMedia, EmailImages::WIDE), $ad);
            }
        }

        return $blocks;
    }

    private function picture(?Media $media, int $width): ?string
    {
        return $media === null ? null : $this->images->forMedia($media, $width);
    }

    private static function filled(?string $html): ?string
    {
        return $html === null || trim(strip_tags($html)) === '' ? null : $html;
    }
}
