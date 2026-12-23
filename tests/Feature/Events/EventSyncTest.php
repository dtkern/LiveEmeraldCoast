<?php

declare(strict_types=1);

use App\Actions\Event\SaveEventAction;
use App\Data\EventData;
use App\Enums\ImportSource;
use App\Events\SiteContentChanged;
use App\Exceptions\SourceException;
use App\Models\Event;
use App\Models\Town;
use App\Services\Events\EventSync;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Support\Facades\Event as EventBus;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2027-01-06 18:00', 'UTC'));
});

function syncEvent(string $id, string $startsAt, array $more = []): EventData
{
    return new EventData(...[
        'externalId' => $id,
        'title' => "Event {$id}",
        'description' => null,
        'startsAt' => CarbonImmutable::parse($startsAt, 'UTC'),
        'endsAt' => null,
        'isAllDay' => false,
        'city' => 'Destin',
        ...$more,
    ]);
}

it('drops what is over or too far ahead and keeps the first of a repeated id', function (): void {
    $result = app(EventSync::class)->sync(ImportSource::Ticketmaster, [
        syncEvent('past', '2027-01-06 10:00'),
        syncEvent('running', '2027-01-06 17:00'),             // estimated end 19:00: still on
        syncEvent('soon', '2027-01-08 01:00'),
        syncEvent('soon', '2027-01-09 01:00', ['title' => 'Second copy']),
        syncEvent('far', '2027-08-01 01:00'),
    ]);
    expect($result->created)->toBe(2)
        ->and(Event::orderBy('external_id')->pluck('external_id')->all())->toBe(['running', 'soon'])
        ->and(Event::where('external_id', 'soon')->value('title'))->toBe('Event soon');
});

it('cleans text, checks links and takes the town\'s coordinates when the source has none', function (): void {
    app(EventSync::class)->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00', [
        'title' => '<b>Boat</b> Parade &amp; Fireworks',
        'description' => '<p>Line one</p><p>Line two</p>',
        'url' => 'javascript:alert(1)',
        'imageUrl' => 'https://img.example.test/a.jpg',
        'priceText' => 'Free',
    ])]);
    expect(Event::sole())->title->toBe('Boat Parade & Fireworks')->description->toBe("Line one\nLine two")
        ->url->toBeNull()->image_url->toBe('https://img.example.test/a.jpg')->price_text->toBe('Free')
        ->latitude->toBe('30.3935000')->town->slug->toBe('destin')
        ->review_status->value->toBe('approved')->slug->toBe('boat-parade-fireworks-2027-01-07');
});

it('skips events off the coast with a capped list of warnings after the reader\'s', function (): void {
    $offCoast = array_map(fn (int $i): EventData => syncEvent("x{$i}", '2027-01-08 01:00', ['city' => 'Miami', 'latitude' => 25.76, 'longitude' => -80.19]), range(1, 25));
    $result = app(EventSync::class)->sync(ImportSource::Ticketmaster, $offCoast, warnings: ['Skipped Show: no date yet.']);
    expect($result->created)->toBe(0)
        ->and($result->warnings)->toHaveCount(20)
        ->and($result->warnings[0])->toBe('Skipped Show: no date yet.')
        ->and($result->warnings[1])->toBe('Skipped "Event x1": not on the coast.')
        ->and($result->warnings[19])->toBe('…and 7 more skipped.');
});

it('uses the default town when nothing else places an event', function (): void {
    app(EventSync::class)->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00', ['city' => null])], 'niceville');
    expect(Event::sole()->town->slug)->toBe('niceville');
});

it('updates only unlocked fields, marks missing events and brings them back', function (): void {
    $sync = app(EventSync::class);
    $sync->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00'), syncEvent('b', '2027-01-09 01:00')]);
    Event::where('external_id', 'a')->update(['title' => 'Owner title', 'locked_fields' => json_encode(['title'])]);

    $result = $sync->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00', ['title' => 'Source title', 'venueName' => 'New Hall'])]);
    expect($result)->updated->toBe(1)->hidden->toBe(1)->created->toBe(0)
        ->and(Event::where('external_id', 'a')->first())->title->toBe('Owner title')->venue_name->toBe('New Hall')
        ->and(Event::where('external_id', 'b')->first()->missing_since)->not->toBeNull();

    $again = $sync->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00', ['venueName' => 'New Hall']), syncEvent('b', '2027-01-09 01:00')]);
    expect($again)->unchanged->toBe(1)->updated->toBe(1)
        ->and(Event::where('external_id', 'b')->first()->missing_since)->toBeNull()
        ->and(Event::count())->toBe(2);
});

it('refuses an empty answer while five or more events are on file', function (): void {
    Event::factory()->count(5)->imported(ImportSource::Ticketmaster)->create();
    expect(fn () => app(EventSync::class)->sync(ImportSource::Ticketmaster, [syncEvent('past', '2027-01-01 10:00')]))
        ->toThrow(SourceException::class, 'Events (Ticketmaster): returned no upcoming events; keeping the 5 on file. Nothing was changed.');
    expect(Event::whereNotNull('missing_since')->count())->toBe(0);
});

it('accepts an empty answer when few events are on file', function (): void {
    Event::factory()->count(4)->imported(ImportSource::Ticketmaster)->create();
    expect(app(EventSync::class)->sync(ImportSource::Ticketmaster, [])->hidden)->toBe(4);
});

it('stores an all-day event as whole coast days and folds duplicates afterwards', function (): void {
    EventBus::fake([SiteContentChanged::class]);
    $owner = Event::factory()->create(['title' => 'Seafood Festival', 'town_id' => Town::where('slug', 'destin')->value('id'), 'starts_at' => '2027-01-09 16:00', 'ends_at' => '2027-01-09 22:00']);
    app(EventSync::class)->sync(ImportSource::Ticketmaster, [syncEvent('fest', '2027-01-09 06:00', [
        'title' => 'Seafood Festival 2027', 'isAllDay' => true, 'endsAt' => CarbonImmutable::parse('2027-01-10 06:00', 'UTC'),
    ])]);
    expect(Event::where('external_id', 'fest')->first())
        ->is_all_day->toBeTrue()->starts_at->toDateTimeString()->toBe('2027-01-09 06:00:00')->ends_at->toDateTimeString()->toBe('2027-01-11 05:59:59')
        ->duplicate_of_id->toBe($owner->id);
    EventBus::assertDispatched(SiteContentChanged::class);
});

it('skips an event whose title is empty once cleaned', function (): void {
    $result = app(EventSync::class)->sync(ImportSource::Ticketmaster, [syncEvent('blank', '2027-01-08 01:00', ['title' => '<p> </p>'])]);
    expect($result)->created->toBe(0)->warnings->toBe(['Skipped blank: no title.']);
});

it('keeps the owner\'s times together when the source sends its own again', function (): void {
    $sync = app(EventSync::class);
    $sync->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00'), syncEvent('b', '2027-01-09 01:00')]);

    $a = app(SaveEventAction::class)->execute(Event::where('external_id', 'a')->first(), ['ends_at' => '2027-01-08 05:00']);
    $b = app(SaveEventAction::class)->execute(Event::where('external_id', 'b')->first(), ['starts_at' => '2027-01-09 02:00']);
    expect($a->end_is_estimated)->toBeFalse();

    $sync->sync(ImportSource::Ticketmaster, [
        syncEvent('a', '2027-01-08 01:00'),
        syncEvent('b', '2027-01-09 01:00', ['endsAt' => CarbonImmutable::parse('2027-01-09 01:30', 'UTC')]),
    ]);

    expect($a->fresh())->ends_at->toDateTimeString()->toBe('2027-01-08 05:00:00')->end_is_estimated->toBeFalse()
        ->and($b->fresh())->starts_at->toDateTimeString()->toBe('2027-01-09 02:00:00')
        ->and($b->fresh()->ends_at->greaterThan($b->fresh()->starts_at))->toBeTrue();
});

it('treats an older lock on one time field as a lock on all of them', function (): void {
    $sync = app(EventSync::class);
    $sync->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00')]);
    Event::where('external_id', 'a')->update(['ends_at' => '2027-01-08 05:00:00', 'end_is_estimated' => false, 'locked_fields' => json_encode(['ends_at'])]);

    $sync->sync(ImportSource::Ticketmaster, [syncEvent('a', '2027-01-08 01:00')]);

    expect(Event::where('external_id', 'a')->first())->ends_at->toDateTimeString()->toBe('2027-01-08 05:00:00')->end_is_estimated->toBeFalse();
});
