<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Event;
use App\Models\Media;
use App\Models\Town;
use App\Services\Content\LiveSections\EventsInAreaSection;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-23 18:00', 'UTC'));   // Wednesday
});

function eventInTown(string $townSlug, string $title, string $startsAtUtc): Event
{
    $startsAt = CarbonImmutable::parse($startsAtUtc, 'UTC');

    return Event::factory()->create(['title' => $title, 'town_id' => Town::where('slug', $townSlug)->value('id'), 'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(2)]);
}

it('fills a town page with this weekend and links the weekend page', function (): void {
    eventInTown('destin', 'Boat Parade', '2026-12-26 23:00');
    eventInTown('niceville', 'Niceville Concert', '2026-12-25 23:00');
    eventInTown('destin', 'Tonight', '2026-12-24 01:00');
    eventInTown('pensacola', 'Pensacola Show', '2026-12-26 23:00');
    $html = $this->get('/towns/destin')->assertOk()->getContent();
    expect($html)->toContain('This weekend')->toContain('Boat Parade')->toContain('Niceville Concert')
        ->not->toContain('Tonight')->not->toContain('Pensacola Show')
        ->toContain('See this weekend in Destin')->toContain('href="'.route('towns.weekend', 'destin').'"');
});

it('lists upcoming events of an area and links its events list', function (): void {
    $area = Area::where('slug', 'pensacola')->firstOrFail();
    eventInTown('pensacola', 'Pensacola Show', '2026-12-26 23:00');
    eventInTown('destin', 'Boat Parade', '2026-12-26 23:00');
    $html = renderLiveSection('events_in_area', 'list', [], new PageContext(null, $area));
    expect($html)->toContain('Events in this area')->toContain('Pensacola Show')->not->toContain('Boat Parade')
        ->toContain('All events in '.e($area->name))->toContain('href="'.e(route('events.index', ['area' => $area->slug])).'"');
});

it('reads the towns of the areas of a beach\'s town', function (): void {
    $town = Town::where('slug', 'destin')->firstOrFail();
    $beach = Beach::factory()->create(['town_id' => $town->id]);
    eventInTown('niceville', 'Niceville Concert', '2026-12-25 23:00');
    eventInTown('pensacola', 'Pensacola Show', '2026-12-26 23:00');
    $html = renderLiveSection('events_in_area', 'list', ['limit' => 4], PageContext::forRequest($beach));
    expect($html)->toContain('Niceville Concert')->not->toContain('Pensacola Show');
});

it('reads the visitor\'s town with no page subject, under the owner\'s heading', function (): void {
    eventInTown('destin', 'Boat Parade', '2026-12-26 23:00');
    eventInTown('pensacola', 'Pensacola Show', '2026-12-26 23:00');
    request()->cookies->set('lec_town', 'pensacola');
    $html = renderLiveSection('events_in_area', 'cards', ['heading' => 'Coming up'], new PageContext(null, null));
    expect($html)->toContain('Coming up')->toContain('Pensacola Show')->not->toContain('Boat Parade');
});

it('says so when an area has no events', function (): void {
    $html = renderLiveSection('events_in_area', 'cards', ['window' => 'upcoming'], new PageContext(null, Area::where('slug', 'pensacola')->firstOrFail()));
    expect($html)->toContain('Events in this area')->toContain('No upcoming events are listed for this area yet.');
});

it('clamps the limit', function (): void {
    expect(EventsInAreaSection::limit(50))->toBe(12)->and(EventsInAreaSection::limit(1))->toBe(3)
        ->and(EventsInAreaSection::limit(null))->toBe(6)->and(EventsInAreaSection::limit('8'))->toBe(8);
    foreach (range(1, 14) as $i) {
        eventInTown('pensacola', "Show {$i}", '2026-12-26 23:00');
    }
    $html = renderLiveSection('events_in_area', 'list', ['limit' => 50], new PageContext(null, Area::where('slug', 'pensacola')->firstOrFail()));
    expect(substr_count($html, 'data-area-event'))->toBe(12);
});

it('says nothing is listed this weekend when only the weekend is empty', function (): void {
    $html = renderLiveSection('events_in_area', 'cards', ['window' => 'weekend'], new PageContext(null, Area::where('slug', 'pensacola')->firstOrFail()));
    $list = renderLiveSection('events_in_area', 'list', ['window' => 'weekend'], new PageContext(null, Area::where('slug', 'pensacola')->firstOrFail()));

    expect($html)->toContain('Nothing is listed for this weekend yet.')->not->toContain('No upcoming events are listed for this area yet.')
        ->and($list)->toContain('Nothing is listed for this weekend yet.');
});

it('loads the pictures of the event cards in one query', function (): void {
    $town = Town::where('slug', 'destin')->firstOrFail();
    foreach (range(1, 4) as $i) {
        Event::factory()->for($town)->create(['image_media_id' => Media::factory()->create()->id, 'starts_at' => now()->addDays($i), 'ends_at' => now()->addDays($i)->addHours(2)]);
    }
    DB::enableQueryLog();

    renderLiveSection('events_in_area', 'cards', [], new PageContext($town, $town->areas->first()));

    $media = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'from `media`'));
    expect($media)->toHaveCount(1);
});
