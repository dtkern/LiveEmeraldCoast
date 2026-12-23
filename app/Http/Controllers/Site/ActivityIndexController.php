<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Enums\ActivityCategory;
use App\Enums\PlaceCategory;
use App\Enums\PlaceKind;
use App\Models\Area;
use App\Repositories\ActivityRepository;
use App\Repositories\AreaRepository;
use App\Repositories\PlaceRepository;
use App\Services\Ads\SponsoredCards;
use App\Services\Affiliates\AffiliateLinks;
use App\Services\Location\CurrentTown;
use App\Services\Seo\SeoMetaBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * `/things-to-do` of one area (`?area=`, `all`, or the visitor's), in two
 * parts: the partners' tours and activities, best rated first (at most
 * ACTIVITY_LIMIT), and OpenStreetMap's attractions, nearest first, 24 a
 * page. `?category=` narrows to one activity category or one group of
 * attractions, and shows only that part. With GetYourGuide switched on,
 * its tours link sits under the activities: for the visitor's town when it
 * is in the area, else for the area's namesake town. The category sponsor
 * of the chip (an activity category, else every chip: "do") sits under the chips.
 */
final readonly class ActivityIndexController
{
    public const int PER_PAGE = 24;

    public const int ACTIVITY_LIMIT = 24;

    /** @var array<string, array{0: string, 1: list<PlaceKind>}> chip value => [label, kinds] */
    public const array PLACE_GROUPS = [
        'attractions' => ['Attractions', [PlaceKind::Attraction, PlaceKind::ThemePark, PlaceKind::WaterPark, PlaceKind::Aquarium, PlaceKind::Zoo, PlaceKind::Viewpoint]],
        'museums' => ['Museums', [PlaceKind::Museum, PlaceKind::Gallery]],
        'golf' => ['Golf', [PlaceKind::GolfCourse]],
        'marinas' => ['Marinas', [PlaceKind::Marina]],
        'mini-golf' => ['Mini golf and arcades', [PlaceKind::MiniGolf, PlaceKind::Arcade]],
    ];

    public function __construct(
        private ActivityRepository $activities,
        private PlaceRepository $places,
        private AreaRepository $areas,
        private CurrentTown $currentTown,
        private SeoMetaBuilder $seo,
        private AffiliateLinks $affiliateLinks,
        private SponsoredCards $sponsoredCards,
    ) {}

    public function __invoke(Request $request): View
    {
        $areas = $this->areas->ordered();
        $asked = $request->query('area');
        $all = $asked === 'all';
        $area = is_string($asked) && ! $all ? $areas->firstWhere('slug', $asked) : null;
        $chosen = $all || $area !== null;
        $town = $this->currentTown->town();

        if (! $chosen) {
            $area = $town === null ? null : $areas->first(fn (Area $candidate): bool => $candidate->towns->contains('id', $town->id));
        }

        $townIds = $area?->towns->modelKeys();
        $askedCategory = $request->query('category');
        $activityCategory = is_string($askedCategory) ? ActivityCategory::tryFrom($askedCategory) : null;
        $placeGroup = is_string($askedCategory) && isset(self::PLACE_GROUPS[$askedCategory]) ? $askedCategory : null;

        $activityCounts = $this->activities->categoryCounts($townIds);
        $kindCounts = $this->places->listedKindCounts(PlaceCategory::Do, $townIds);
        $groups = array_filter(
            self::PLACE_GROUPS,
            fn (array $group): bool => array_sum(array_map(fn (PlaceKind $kind): int => $kindCounts[$kind->value] ?? 0, $group[1])) > 0,
        );

        $activities = $placeGroup === null ? $this->activities->bestRated($townIds, $activityCategory, self::ACTIVITY_LIMIT) : null;
        $places = $activityCategory === null
            ? $this->places->paginateListedOfKinds(PlaceCategory::Do, $townIds, $placeGroup === null ? [] : self::PLACE_GROUPS[$placeGroup][1], $town, self::PER_PAGE)->withQueryString()
            : null;

        $linkTown = $area !== null && ($town === null || ! $area->towns->contains('id', $town->id)) ? ($area->towns->firstWhere('slug', $area->slug) ?? $area->towns->first()) : $town;

        return view('site.activities.index', [
            'areas' => $areas,
            'area' => $area,
            'selected' => $activityCategory !== null ? $activityCategory->value : $placeGroup,
            'activityChips' => array_map(fn (string $value): ActivityCategory => ActivityCategory::from($value), array_keys($activityCounts)),
            'placeChips' => array_map(fn (array $group): string => $group[0], $groups),
            'activities' => $activities,
            'moreActivities' => $activities !== null && array_sum($activityCounts) > $activities->count() && $activityCategory === null,
            'places' => $places,
            'sponsor' => $this->sponsoredCards->forCategory($activityCategory === null ? ['do'] : [$activityCategory->value, 'do'], $area),
            'toursLink' => $activities !== null && $linkTown !== null ? $this->affiliateLinks->forTown($linkTown) : null,
            'seo' => $this->seo->forActivities($area, $places?->currentPage() ?? 1, $chosen),
        ]);
    }
}
