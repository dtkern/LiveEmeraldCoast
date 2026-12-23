<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\Area;
use App\Models\Event;
use App\Repositories\AreaRepository;
use App\Repositories\EventRepository;
use App\Services\Location\CurrentTown;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\EventTimes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * `/events`: the listed events of one area (`?area=`), or of every area
 * (`?area=all`), 30 a page under day headings. Without a known area it is
 * the visitor's town's first area, else every area.
 */
final readonly class EventIndexController
{
    public const int PER_PAGE = 30;

    public function __construct(
        private EventRepository $events,
        private AreaRepository $areas,
        private CurrentTown $currentTown,
        private SeoMetaBuilder $seo,
    ) {}

    public function __invoke(Request $request): View
    {
        $areas = $this->areas->ordered();
        $asked = $request->query('area');
        $all = $asked === 'all';
        $area = is_string($asked) && ! $all ? $areas->firstWhere('slug', $asked) : null;
        $chosen = $all || $area !== null;

        if (! $chosen) {
            $town = $this->currentTown->town();
            $area = $town === null ? null : $areas->first(fn (Area $candidate): bool => $candidate->towns->contains('id', $town->id));
        }

        $events = $this->events->paginateListedInTowns($area?->towns->modelKeys(), self::PER_PAGE)->withQueryString();
        $days = [];

        foreach ($events->items() as $event) {
            /** @var Event $event */
            $days[EventTimes::dayHeading($event->starts_at)][] = $event;
        }

        return view('site.events.index', [
            'areas' => $areas,
            'area' => $area,
            'events' => $events,
            'days' => $days,
            'seo' => $this->seo->forEvents($area, $events->currentPage(), $chosen),
        ]);
    }
}
