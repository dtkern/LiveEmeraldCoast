<?php

declare(strict_types=1);

use App\Actions\Event\MarkDuplicateEventsAction;
use App\Actions\Event\SaveEventAction;
use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Events\SiteContentChanged;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Event as EventBus;

it('keeps the member event and folds the imported copy into it', function (): void {
    $member = Event::factory()->ofMember(User::factory()->create())->create(['title' => 'Mystic Pizza the Musical']);
    $imported = Event::factory()->imported(ImportSource::Ticketmaster)->create(['title' => 'MYSTIC PIZZA The Musical', 'town_id' => $member->town_id, 'starts_at' => $member->starts_at, 'ends_at' => $member->ends_at]);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(1)
        ->and($imported->fresh()->duplicate_of_id)->toBe($member->id)
        ->and($member->fresh()->duplicate_of_id)->toBeNull()
        ->and(app(MarkDuplicateEventsAction::class)->execute())->toBe(1);   // idempotent
});

it('respects the owner saying two events are not the same', function (): void {
    $member = Event::factory()->ofMember(User::factory()->create())->create(['title' => 'Mystic Pizza the Musical']);
    $imported = Event::factory()->imported(ImportSource::Ticketmaster)->create(['title' => 'MYSTIC PIZZA The Musical', 'town_id' => $member->town_id, 'starts_at' => $member->starts_at, 'ends_at' => $member->ends_at]);
    app(MarkDuplicateEventsAction::class)->execute();
    app(SaveEventAction::class)->execute($imported->fresh(), ['duplicate_of_id' => null]);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(0)
        ->and($imported->fresh()->duplicate_of_id)->toBeNull();
});

it('picks the owner event over a member one, and the lowest id among equals', function (): void {
    $first = Event::factory()->imported(ImportSource::Ticketmaster)->create(['title' => 'Boat Parade']);
    $same = ['title' => 'Boat Parade', 'town_id' => $first->town_id, 'starts_at' => $first->starts_at, 'ends_at' => $first->ends_at];
    $second = Event::factory()->imported(ImportSource::Ticketmaster)->create($same);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(1)
        ->and($second->fresh()->duplicate_of_id)->toBe($first->id);

    $member = Event::factory()->ofMember(User::factory()->create())->create($same);
    $owner = Event::factory()->create($same);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(3)
        ->and($first->fresh()->duplicate_of_id)->toBe($owner->id)
        ->and($second->fresh()->duplicate_of_id)->toBe($owner->id)
        ->and($member->fresh()->duplicate_of_id)->toBe($owner->id)
        ->and($owner->fresh()->duplicate_of_id)->toBeNull();
});

it('joins a chain of matches into one group', function (): void {
    // A matches B, B matches C, but A and C share too few words to match on their own.
    $a = Event::factory()->create(['title' => 'Mystic Pizza The Musical']);
    $at = ['town_id' => $a->town_id, 'starts_at' => $a->starts_at, 'ends_at' => $a->ends_at];
    $b = Event::factory()->imported(ImportSource::Ticketmaster)->create(['title' => 'Mystic Pizza The Musical Touring', ...$at]);
    $c = Event::factory()->imported(ImportSource::Ticketmaster)->create(['title' => 'Pizza Musical Touring Company', ...$at]);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(2)
        ->and($b->fresh()->duplicate_of_id)->toBe($a->id)
        ->and($c->fresh()->duplicate_of_id)->toBe($a->id);
});

it('frees the copies when their canonical event is canceled', function (): void {
    $canonical = Event::factory()->create(['title' => 'Boat Parade']);
    $copy = Event::factory()->imported(ImportSource::Ticketmaster)->create(['title' => 'Boat Parade', 'town_id' => $canonical->town_id, 'starts_at' => $canonical->starts_at, 'ends_at' => $canonical->ends_at]);
    app(MarkDuplicateEventsAction::class)->execute();
    $canonical->update(['status' => EventStatus::Canceled]);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(0)
        ->and($copy->fresh()->duplicate_of_id)->toBeNull();
});

it('keeps a locked duplicate as it is and never makes it the canonical event', function (): void {
    $other = Event::factory()->create(['title' => 'Something else']);
    $locked = Event::factory()->create(['title' => 'Boat Parade', 'duplicate_of_id' => $other->id, 'locked_fields' => ['duplicate_of_id']]);
    $copy = Event::factory()->imported(ImportSource::Ticketmaster)->create(['title' => 'Boat Parade', 'town_id' => $locked->town_id, 'starts_at' => $locked->starts_at, 'ends_at' => $locked->ends_at]);
    app(MarkDuplicateEventsAction::class)->execute();
    expect($locked->fresh()->duplicate_of_id)->toBe($other->id)
        ->and($copy->fresh()->duplicate_of_id)->toBeNull();
});

it('leaves pending, hidden and past events alone and announces only a change', function (): void {
    EventBus::fake([SiteContentChanged::class]);
    $canonical = Event::factory()->create(['title' => 'Boat Parade']);
    $at = ['title' => 'Boat Parade', 'town_id' => $canonical->town_id, 'starts_at' => $canonical->starts_at, 'ends_at' => $canonical->ends_at];
    $pending = Event::factory()->pending()->create($at);
    $hidden = Event::factory()->imported(ImportSource::Ticketmaster)->create([...$at, 'is_visible' => false]);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(0)
        ->and($pending->fresh()->duplicate_of_id)->toBeNull()
        ->and($hidden->fresh()->duplicate_of_id)->toBeNull();
    EventBus::assertNotDispatched(SiteContentChanged::class);

    Event::factory()->imported(ImportSource::Ticketmaster)->create($at);
    app(MarkDuplicateEventsAction::class)->execute();
    EventBus::assertDispatched(SiteContentChanged::class);
});
