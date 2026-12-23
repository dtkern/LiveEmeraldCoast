<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Town;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2027-01-06 18:00', 'UTC'));
});

function eventIn(string $townSlug, string $title, string $startsAtUtc): Event
{
    $startsAt = CarbonImmutable::parse($startsAtUtc, 'UTC');

    return Event::factory()->create(['title' => $title, 'town_id' => Town::where('slug', $townSlug)->value('id'), 'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(2)]);
}

it('lists the events of the visitor\'s area under day headings', function (): void {
    eventIn('destin', 'Destin Boat Parade', '2027-01-10 00:00');      // Sat Jan 9, 6 PM
    eventIn('niceville', 'Niceville Concert', '2027-01-09 01:00');    // Fri Jan 8, 7 PM
    eventIn('pensacola', 'Pensacola Show', '2027-01-09 01:00');
    $this->withCookie('lec_town', 'destin')->get('/events')->assertOk()
        ->assertSeeInOrder(['Friday, January 8', 'Niceville Concert', 'Saturday, January 9', 'Destin Boat Parade'])
        ->assertDontSee('Pensacola Show')
        ->assertSee('aria-current="page"', false)
        ->assertSee('Events in Miramar Beach / Destin', false);
});

it('picks an area from the address, or every area, and falls back from a made-up one', function (): void {
    eventIn('destin', 'Destin Boat Parade', '2027-01-10 00:00');
    eventIn('pensacola', 'Pensacola Show', '2027-01-09 01:00');
    $this->withCookie('lec_town', 'destin')->get('/events?area=pensacola')->assertSee('Pensacola Show')->assertDontSee('Destin Boat Parade');
    $this->get('/events?area=all')->assertSee('Pensacola Show')->assertSee('Destin Boat Parade')->assertSee('Events on the Emerald Coast', false);
    $this->withCookie('lec_town', 'destin')->get('/events?area=nowhere')->assertOk()->assertSee('Destin Boat Parade')->assertDontSee('Pensacola Show');
});

it('says so when nothing is listed', function (): void {
    $this->get('/events?area=pensacola')->assertOk()->assertSee('No upcoming events are listed here yet.');
});

it('pages the list with prev and next links', function (): void {
    $destin = Town::where('slug', 'destin')->value('id');
    Event::factory()->count(31)->create(['town_id' => $destin]);
    $this->get('/events?area=destin')->assertSee('rel="next"', false)->assertDontSee('rel="prev"', false);
    $this->get('/events?area=destin&page=2')->assertSee('rel="prev"', false)->assertSee('page 2', false)
        ->assertSee('<link rel="canonical" href="http://localhost/events?area=destin&amp;page=2">', false);
    $this->withCookie('lec_town', 'destin')->get('/events')->assertSee('<link rel="canonical" href="http://localhost/events">', false);
});

it('shows each event with its date, time, venue and town', function (): void {
    $event = eventIn('destin', 'Destin Boat Parade', '2027-01-10 00:00');
    $event->update(['venue_name' => 'Harborwalk Village']);
    $this->get('/events?area=destin')->assertSee(route('events.show', $event->slug), false)->assertSee('6:00 PM')->assertSee('Harborwalk Village · Destin');
});

it('turns on the Events menu item and tab', function (): void {
    $this->get('/events')->assertSee('href="'.route('events.index').'"', false);
});
