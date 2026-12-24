<?php

declare(strict_types=1);

use App\Enums\EventOrigin;
use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Enums\ReviewStatus;
use App\Models\Event;
use App\Models\Town;
use App\Models\User;
use App\Repositories\EventRepository;
use App\Support\EventSlug;
use Carbon\CarbonImmutable;

it('lists only approved, visible, scheduled events that are not over', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 05:30', 'UTC'));   // 11:30 PM Dec 21 in Chicago
    $listed = Event::factory()->create(['title' => 'Listed']);
    $today = Event::factory()->allDayOn('2026-12-21')->create(['title' => 'All day today']);
    Event::factory()->pending()->create();
    Event::factory()->create(['review_status' => ReviewStatus::Rejected]);
    Event::factory()->create(['review_status' => ReviewStatus::Removed]);
    Event::factory()->create(['is_visible' => false]);
    Event::factory()->create(['missing_since' => now()]);
    Event::factory()->create(['status' => EventStatus::Canceled]);
    Event::factory()->create(['status' => EventStatus::Postponed]);
    Event::factory()->create(['duplicate_of_id' => $listed->id]);
    Event::factory()->create(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHours(3)]);
    expect(app(EventRepository::class)->listed()->pluck('title')->sort()->values()->all())->toBe(['All day today', 'Listed']);
});

it('tells where an event came from', function (): void {
    $member = User::factory()->create();
    expect(EventOrigin::of(Event::factory()->make()))->toBe(EventOrigin::Owner)
        ->and(EventOrigin::of(Event::factory()->ofMember($member)->make()))->toBe(EventOrigin::Member)
        ->and(EventOrigin::of(Event::factory()->imported(ImportSource::Ticketmaster)->make(['submitted_by_id' => $member->id])))->toBe(EventOrigin::Imported)
        ->and(EventOrigin::Member->label())->toBe('Member')
        ->and(ReviewStatus::Rejected->label())->toBe('Not approved')
        ->and(EventStatus::Canceled->label())->toBe('Canceled');
});

it('lists the listed events of some towns that overlap a window, by start', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-06 18:00', 'UTC'));
    [$destin, $niceville, $other] = Town::factory()->count(3)->create();
    Event::factory()->for($destin)->create(['title' => 'Later', 'starts_at' => '2027-01-09 20:00', 'ends_at' => '2027-01-09 22:00']);
    Event::factory()->for($niceville)->create(['title' => 'Running', 'starts_at' => '2027-01-08 12:00', 'ends_at' => '2027-01-10 12:00']);
    Event::factory()->for($destin)->create(['title' => 'After window', 'starts_at' => '2027-01-12 20:00', 'ends_at' => '2027-01-12 22:00']);
    Event::factory()->for($other)->create(['title' => 'Elsewhere', 'starts_at' => '2027-01-09 20:00', 'ends_at' => '2027-01-09 22:00']);
    Event::factory()->for($destin)->pending()->create(['title' => 'Pending', 'starts_at' => '2027-01-09 20:00', 'ends_at' => '2027-01-09 22:00']);

    $events = app(EventRepository::class)->listedInTowns([$destin->id, $niceville->id], CarbonImmutable::parse('2027-01-09 06:00', 'UTC'), CarbonImmutable::parse('2027-01-11 06:00', 'UTC'), 10);

    expect($events->pluck('title')->all())->toBe(['Running', 'Later'])
        ->and($events->first()->relationLoaded('town'))->toBeTrue()
        ->and(app(EventRepository::class)->listedInTowns([$destin->id], null, null, 1)->pluck('title')->all())->toBe(['Later']);
});

it('pages the listed events of every town or of some', function (): void {
    [$a, $b] = Town::factory()->count(2)->create();
    Event::factory()->for($a)->count(2)->create();
    Event::factory()->for($b)->create();
    $repository = app(EventRepository::class);
    expect($repository->paginateListedInTowns(null, 30)->total())->toBe(3)
        ->and($repository->paginateListedInTowns([$a->id], 30)->total())->toBe(2)
        ->and($repository->paginateListedInTowns([], 30)->total())->toBe(0);
});

it('finds events by slug and by source id, the upcoming ones of a source, and counts pending', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-06 18:00', 'UTC'));
    $event = Event::factory()->imported(ImportSource::Ticketmaster)->create(['external_id' => 'tm-1', 'slug' => 'big-show-2027-01-07']);
    Event::factory()->imported(ImportSource::Ticketmaster)->create(['missing_since' => now()]);
    Event::factory()->imported(ImportSource::Ticketmaster)->create(['starts_at' => now()->subDay(), 'ends_at' => now()->subHours(20)]);
    Event::factory()->pending()->count(2)->create();
    $repository = app(EventRepository::class);
    expect($repository->findBySlug('big-show-2027-01-07')?->id)->toBe($event->id)
        ->and($repository->bySourceAndExternalId(ImportSource::Ticketmaster, 'tm-1')?->id)->toBe($event->id)
        ->and($repository->bySourceAndExternalId(ImportSource::Ticketmaster, 'tm-2'))->toBeNull()
        ->and($repository->upcomingOfSource(ImportSource::Ticketmaster)->pluck('id')->all())->toBe([$event->id])
        ->and($repository->pendingCount())->toBe(2);
});

it('makes a dated slug and numbers a taken one', function (): void {
    Event::factory()->create(['slug' => 'sunset-concert-2027-01-15']);
    expect(EventSlug::for('Sunset Concert', CarbonImmutable::parse('2027-01-16 00:00', 'UTC')))->toBe('sunset-concert-2027-01-15-2');
});

it('leaves events of a hidden town off the lists and still opens their page', function (): void {
    $town = Town::factory()->hidden()->create();
    $event = Event::factory()->for($town)->create(['title' => 'Cove party', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2)]);

    expect(app(EventRepository::class)->listed()->pluck('title')->all())->not->toContain('Cove party');
    $this->get('/events?area=all')->assertOk()->assertDontSee('Cove party');
    $this->get('/events/'.$event->slug)->assertOk();
});
