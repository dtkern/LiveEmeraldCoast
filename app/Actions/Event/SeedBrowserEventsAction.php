<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Models\User;
use App\Repositories\EventRepository;
use App\Repositories\TownRepository;
use App\Support\EventTimes;
use App\Support\Weekend;
use Carbon\CarbonImmutable;

/**
 * The browser suite's events, relative to seed time: in the Destin area a
 * Saturday-evening event on the coming weekend (from now, when Saturday
 * evening has passed), an all-day weekend market in Niceville and a
 * Wednesday after the weekend, plus an event the member shared that waits
 * for review. Every earlier "E2E …" event and the member's own are
 * deleted first, so each run starts the same. Only `lec:browser:seed`
 * runs it.
 */
final readonly class SeedBrowserEventsAction
{
    public const string PENDING_TITLE = 'E2E Pending Cleanup';

    public function __construct(
        private EventRepository $events,
        private TownRepository $towns,
        private SaveEventAction $save,
        private SubmitEventAction $submit,
    ) {}

    public function execute(User $member): void
    {
        foreach ($this->events->browserSuiteEvents($member->id) as $event) {
            $this->events->delete($event);
        }

        $destin = $this->towns->findBySlug('destin');
        $niceville = $this->towns->findBySlug('niceville');

        if ($destin === null || $niceville === null) {
            return;
        }

        $zone = EventTimes::zone();
        $now = now()->toImmutable();
        [$weekendStart, $weekendEnd] = Weekend::around($now);
        $friday = $weekendStart->setTimezone($zone);
        $saturdayEvening = $friday->addDay()->setTime(19, 0)->utc();
        $boatParade = $saturdayEvening->greaterThan($now) ? $saturdayEvening : $now->startOfMinute();
        $wednesday = $weekendEnd->setTimezone($zone)->next(CarbonImmutable::WEDNESDAY)->setTime(18, 30)->utc();

        $this->save->execute(null, [
            'title' => 'E2E Boat Parade', 'town_id' => $destin->id, 'venue_name' => 'E2E Harborwalk Village',
            'starts_at' => $boatParade->toDateTimeString(), 'ends_at' => $boatParade->addHours(2)->toDateTimeString(),
            'description' => "Lighted boats along the harbor.\n\nBest seen from the boardwalk.", 'url' => 'https://example.com/e2e-boat-parade', 'price_text' => 'Free',
        ]);
        $this->save->execute(null, [
            'title' => 'E2E Winter Market', 'town_id' => $niceville->id, 'venue_name' => 'E2E Town Square', 'is_all_day' => true,
            'starts_at' => $weekendStart->toDateTimeString(), 'ends_at' => $weekendEnd->subDay()->toDateTimeString(),
            'description' => 'Local makers and food trucks, all weekend.',
        ]);
        $this->save->execute(null, [
            'title' => 'E2E Wednesday Trivia', 'town_id' => $destin->id, 'venue_name' => 'E2E Harbor Pub',
            'starts_at' => $wednesday->toDateTimeString(), 'ends_at' => $wednesday->addHours(2)->toDateTimeString(),
            'description' => 'Six rounds, teams of four.',
        ]);

        $this->submit->execute($member, [
            'title' => self::PENDING_TITLE, 'date' => $now->setTimezone($zone)->addDays(10)->format('Y-m-d'), 'start_time' => '09:00',
            'venue_name' => 'E2E Henderson Beach', 'town_id' => $destin->id, 'description' => 'Bring gloves and a bucket.',
        ], null);
    }
}
