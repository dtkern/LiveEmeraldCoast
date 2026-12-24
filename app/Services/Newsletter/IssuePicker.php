<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Enums\AdSlot;
use App\Enums\PlaceCategory;
use App\Models\Area;
use App\Models\NewsletterIssue;
use App\Models\NewsletterIssueArea;
use App\Repositories\ActivityRepository;
use App\Repositories\AreaRepository;
use App\Repositories\EventRepository;
use App\Repositories\HouseAdRepository;
use App\Repositories\NewsletterIssueRepository;
use App\Repositories\PlaceRepository;

/**
 * What one area's part of an issue shows, chosen by fixed rules so the
 * same data always gives the same picks:
 * - events: every listed event of the area's towns overlapping Friday to
 *   the next Friday, by start;
 * - places: three, two from Eat and one from Things to do, own photos
 *   first, none shown in the area's last 8 sent issues; a pinned place
 *   takes the first spot (two Eat spots remain when it is from Things to
 *   do); a category short of places leaves its spot to the other;
 * - an activity: the best rated not shown in the last 8 issues;
 * - the home-area and extra-area own ads for the area and the Thursday.
 */
final readonly class IssuePicker
{
    public const int PLACES = 3;

    public const int ROTATION_ISSUES = 8;

    public function __construct(
        private AreaRepository $areas,
        private EventRepository $events,
        private PlaceRepository $places,
        private ActivityRepository $activities,
        private HouseAdRepository $ads,
        private NewsletterIssueRepository $issues,
    ) {}

    /**
     * @return array{event_ids: list<int>, place_ids: list<int>, activity_id: ?int, home_ad_id: ?int, extra_ad_id: ?int}
     */
    public function forArea(Area $area, NewsletterWeek $week, ?int $pinnedPlaceId, ?NewsletterIssue $exceptIssue): array
    {
        $townIds = $this->areas->townIdsOf($area);
        $recent = $this->issues->recentSentRows($area->id, $week->sendsOn(), $exceptIssue?->id, self::ROTATION_ISSUES);
        $shownPlaces = array_values(array_unique(array_merge([], ...$recent->map(fn (NewsletterIssueArea $row): array => $row->placeIds())->all())));
        $shownActivities = array_values(array_filter($recent->pluck('activity_id')->all(), fn (mixed $id): bool => $id !== null));

        return [
            'event_ids' => $this->events->listedIdsOverlapping($townIds, $week->windowStart(), $week->windowEnd()),
            'place_ids' => $this->places($townIds, $shownPlaces, $pinnedPlaceId),
            'activity_id' => $this->activities->bestRatedIdExcept($townIds, array_map(intval(...), $shownActivities)),
            'home_ad_id' => $this->ads->pick(AdSlot::NewsletterHome, [$area->id], $week->sendsOn())?->id,
            'extra_ad_id' => $this->ads->pick(AdSlot::NewsletterExtra, [$area->id], $week->sendsOn())?->id,
        ];
    }

    /**
     * @param  list<int>  $townIds
     * @param  list<int>  $shown
     * @return list<int>
     */
    private function places(array $townIds, array $shown, ?int $pinnedPlaceId): array
    {
        $pinned = $pinnedPlaceId === null ? null : $this->places->findListed($pinnedPlaceId);
        $except = $pinned === null ? $shown : [...$shown, $pinned->id];
        $wantEat = $pinned === null ? 2 : ($pinned->category === PlaceCategory::Do ? 2 : 1);
        $wantDo = self::PLACES - ($pinned === null ? 0 : 1) - $wantEat;

        $eat = $this->places->listedForNewsletter(PlaceCategory::Eat, $townIds, $except, self::PLACES);
        $do = $this->places->listedForNewsletter(PlaceCategory::Do, $townIds, $except, self::PLACES);

        $picked = [
            ...($pinned === null ? [] : [$pinned->id]),
            ...array_slice($eat, 0, $wantEat),
            ...array_slice($do, 0, $wantDo),
        ];
        $spare = [...array_slice($eat, $wantEat), ...array_slice($do, $wantDo)];

        return array_slice([...$picked, ...$spare], 0, self::PLACES);
    }
}
