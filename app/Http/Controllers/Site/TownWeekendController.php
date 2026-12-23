<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\Event;
use App\Repositories\EventRepository;
use App\Repositories\TownRepository;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\EventTimes;
use App\Support\Weekend;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/**
 * "This weekend in {town}": the listed events of the town and the towns of
 * its areas that overlap the weekend, each once, under the first weekend
 * day it overlaps. A hidden or unknown town is a 404.
 */
final readonly class TownWeekendController
{
    public const int MAX_EVENTS = 200;

    public function __construct(
        private TownRepository $towns,
        private EventRepository $events,
        private SeoMetaBuilder $seo,
    ) {}

    public function __invoke(string $slug): View
    {
        $town = $this->towns->findVisibleBySlug($slug);

        abort_if($town === null, 404);

        $window = Weekend::around(now()->toImmutable());
        $days = ['Friday' => [], 'Saturday' => [], 'Sunday' => []];

        foreach ($this->events->listedInTowns($this->towns->visibleIdsNear($town), $window[0], $window[1], self::MAX_EVENTS) as $event) {
            $first = $event->starts_at->greaterThan($window[0]) ? $event->starts_at : $window[0];
            $days[$first->setTimezone(EventTimes::zone())->format('l')][] = ['event' => $event, 'through' => self::through($event, $window)];
        }

        $area = $town->areas->first();

        return view('site.towns.weekend', [
            'town' => $town,
            'label' => Weekend::label($window),
            'days' => array_filter($days),
            'allEventsUrl' => route('events.index', ['area' => $area === null ? 'all' : $area->slug]),
            'seo' => $this->seo->forTownWeekend($town, $window),
        ]);
    }

    /**
     * "Through Sunday" for an event of more than one day (its weekday while
     * it ends within the weekend, else its date), else null.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     */
    private static function through(Event $event, array $window): ?string
    {
        $zone = EventTimes::zone();
        $multiDay = $event->is_all_day
            ? ! $event->starts_at->setTimezone($zone)->isSameDay($event->ends_at->setTimezone($zone))
            : $event->starts_at->diffInHours($event->ends_at) > 24;

        if (! $multiDay) {
            return null;
        }

        $last = $event->ends_at->setTimezone($zone);

        return 'Through '.($event->ends_at->lessThan($window[1]) ? $last->format('l') : $last->format('D, M j'));
    }
}
