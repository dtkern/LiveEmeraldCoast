<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Models\Event;
use App\Models\Town;
use App\Support\EventTimes;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;

it('labels event times in coast time', function (): void {
    $timed = Event::factory()->make(['starts_at' => '2027-01-11 01:00:00', 'ends_at' => '2027-01-11 03:00:00']);
    $allDay = Event::factory()->make(['is_all_day' => true, 'starts_at' => '2027-04-22 05:00:00', 'ends_at' => '2027-04-26 04:59:59']);
    $estimated = Event::factory()->make(['starts_at' => '2027-01-11 01:00:00', 'ends_at' => '2027-01-11 03:00:00', 'end_is_estimated' => true]);
    expect(EventTimes::label($timed))->toBe('Sun, Jan 10 · 7:00 PM – 9:00 PM')
        ->and(EventTimes::label($allDay))->toBe('Thu, Apr 22 – Sun, Apr 25 · All day')
        ->and(EventTimes::label($estimated))->toBe('Sun, Jan 10 · 7:00 PM');
});

it('labels a one-day all-day event and a timed event that runs past midnight', function (): void {
    $oneDay = Event::factory()->make(['is_all_day' => true, 'starts_at' => '2027-04-22 05:00:00', 'ends_at' => '2027-04-23 04:59:59']);
    $late = Event::factory()->make(['starts_at' => '2027-01-11 03:00:00', 'ends_at' => '2027-01-11 08:00:00']);
    expect(EventTimes::label($oneDay))->toBe('Thu, Apr 22 · All day')
        ->and(EventTimes::label($late))->toBe('Sun, Jan 10 · 9:00 PM – Mon, Jan 11 · 2:00 AM');
});

it('turns local all-day dates into UTC bounds', function (): void {
    $one = EventTimes::allDay(CarbonImmutable::parse('2027-04-22'));
    $span = EventTimes::allDay(CarbonImmutable::parse('2027-01-09'), CarbonImmutable::parse('2027-01-10'));
    expect($one['starts_at']->toDateTimeString())->toBe('2027-04-22 05:00:00')
        ->and($one['ends_at']->toDateTimeString())->toBe('2027-04-23 04:59:59')
        ->and($one['starts_at']->timezoneName)->toBe('UTC')
        ->and($span['starts_at']->toDateTimeString())->toBe('2027-01-09 06:00:00')
        ->and($span['ends_at']->toDateTimeString())->toBe('2027-01-11 05:59:59');
});

it('estimates a missing or backwards end two hours after the start', function (): void {
    $start = CarbonImmutable::parse('2027-01-11 01:00:00', 'UTC');
    $given = EventTimes::endOrEstimate($start, CarbonImmutable::parse('2027-01-11 04:00:00', 'UTC'));
    $missing = EventTimes::endOrEstimate($start, null);
    $backwards = EventTimes::endOrEstimate($start, $start);
    expect($given)->toMatchArray(['end_is_estimated' => false])
        ->and($given['ends_at']->toDateTimeString())->toBe('2027-01-11 04:00:00')
        ->and($missing['ends_at']->toDateTimeString())->toBe('2027-01-11 03:00:00')
        ->and($missing['end_is_estimated'])->toBeTrue()
        ->and($backwards['ends_at']->toDateTimeString())->toBe('2027-01-11 03:00:00')
        ->and($backwards['end_is_estimated'])->toBeTrue();
});

it('heads a day in coast time', function (): void {
    expect(EventTimes::dayHeading(CarbonImmutable::parse('2027-01-10 03:00:00', 'UTC')))->toBe('Saturday, January 9');
});

it('labels an event whose time is not announced "Time TBA"', function (): void {
    $tba = Event::factory()->make(['is_all_day' => true, 'time_tba' => true, 'starts_at' => '2027-04-22 05:00:00', 'ends_at' => '2027-04-23 04:59:59']);

    expect(EventTimes::label($tba))->toBe('Thu, Apr 22 · Time TBA');
});

it('shows "Time TBA" on event cards and in the events list', function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo('2027-04-20 12:00:00');
    $town = Town::where('slug', 'destin')->firstOrFail();
    Event::factory()->for($town)->allDayOn('2027-04-22')->create(['title' => 'Concert TBA', 'time_tba' => true]);

    $cards = renderLiveSection('events_in_area', 'cards', [], new PageContext($town, $town->areas->first()));
    $list = renderLiveSection('events_in_area', 'list', [], new PageContext($town, $town->areas->first()));

    expect($cards)->toContain('Time TBA')->not->toContain('All day')
        ->and($list)->toContain('Time TBA')->not->toContain('All day');
});
