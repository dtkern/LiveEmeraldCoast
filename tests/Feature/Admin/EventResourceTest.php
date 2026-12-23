<?php

declare(strict_types=1);

use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Filament\Admin\Resources\Events\EventResource;
use App\Filament\Admin\Resources\Events\Pages\CreateEvent;
use App\Filament\Admin\Resources\Events\Pages\EditEvent;
use App\Filament\Admin\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\Town;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('lets the owner add an event and locks what they change on an imported one', function (): void {
    $this->seed(AreaSeeder::class);
    Livewire::test(CreateEvent::class)->fillForm(['title' => 'Sunset Concert', 'starts_at' => '2027-01-15 18:00', 'town_id' => Town::where('slug', 'destin')->value('id')])
        ->call('create')->assertHasNoFormErrors();
    expect(Event::where('title', 'Sunset Concert')->first())->slug->toBe('sunset-concert-2027-01-15')
        ->starts_at->toDateTimeString()->toBe('2027-01-16 00:00:00')->latitude->toBe('30.3935000');
    $imported = Event::factory()->imported(ImportSource::Ticketmaster)->create();
    Livewire::test(EditEvent::class, ['record' => $imported->id])->fillForm(['title' => 'Better title'])->call('save');
    expect($imported->fresh()->locked_fields)->toBe(['title']);
    Livewire::test(EditEvent::class, ['record' => $imported->id])->callAction('unlock');
    expect($imported->fresh()->locked_fields)->toBeNull();
});

it('estimates the end of a new event and stores an all-day one as whole coast days', function (): void {
    $town = Town::factory()->create();
    Livewire::test(CreateEvent::class)->fillForm(['title' => 'Timed', 'starts_at' => '2027-01-15 18:00', 'town_id' => $town->id])
        ->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateEvent::class)->fillForm(['title' => 'Fair', 'is_all_day' => true, 'starts_at' => '2027-04-22 00:00', 'ends_at' => '2027-04-25 00:00', 'town_id' => $town->id])
        ->call('create')->assertHasNoFormErrors();
    expect(Event::where('title', 'Timed')->first())->ends_at->toDateTimeString()->toBe('2027-01-16 02:00:00')->end_is_estimated->toBeTrue()
        ->and(Event::where('title', 'Fair')->first())->starts_at->toDateTimeString()->toBe('2027-04-22 05:00:00')
        ->ends_at->toDateTimeString()->toBe('2027-04-26 04:59:59')->end_is_estimated->toBeFalse();
});

it('refuses a link that is not http(s), an end before the start and a hidden town', function (): void {
    $hidden = Town::factory()->hidden()->create();
    Livewire::test(CreateEvent::class)->fillForm([
        'title' => 'Bad', 'starts_at' => '2027-01-15 18:00', 'ends_at' => '2027-01-15 17:00', 'town_id' => $hidden->id, 'url' => 'javascript:alert(1)',
    ])->call('create')->assertHasFormErrors(['url', 'ends_at', 'town_id']);
    Livewire::test(CreateEvent::class)->fillForm([
        'title' => 'Bad', 'starts_at' => '2027-01-15 18:00', 'town_id' => Town::factory()->create()->id, 'url' => '/a-page-on-the-site',
    ])->call('create')->assertHasFormErrors(['url' => fn (array $rules, array $messages): bool => in_array('The link must start with http:// or https://.', $messages, true)]);
    expect(Event::count())->toBe(0);
});

it('locks the owner\'s "not the same event" on an event of any origin', function (): void {
    $canonical = Event::factory()->create();
    $own = Event::factory()->create(['duplicate_of_id' => $canonical->id]);
    Livewire::test(EditEvent::class, ['record' => $own->id])->fillForm(['duplicate_of_id' => null])->call('save')->assertHasNoFormErrors();
    expect($own->fresh())->duplicate_of_id->toBeNull()->locked_fields->toBe(['duplicate_of_id']);
});

it('does not lock fields the owner changes on their own event', function (): void {
    $own = Event::factory()->create();
    Livewire::test(EditEvent::class, ['record' => $own->id])->fillForm(['title' => 'New title'])->call('save')->assertHasNoFormErrors();
    expect($own->fresh())->title->toBe('New title')->locked_fields->toBeNull();
});

it('shows the unlock action only on a locked imported event', function (): void {
    $plain = Event::factory()->imported(ImportSource::Ticketmaster)->create();
    $locked = Event::factory()->imported(ImportSource::Ticketmaster)->create(['locked_fields' => ['title']]);
    Livewire::test(EditEvent::class, ['record' => $plain->id])->assertActionHidden('unlock');
    Livewire::test(EditEvent::class, ['record' => $locked->id])->assertActionVisible('unlock');
});

it('flags what needs the owner\'s attention and sorts events into tabs', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-06 18:00', 'UTC'));
    $ok = Event::factory()->create(['title' => 'Fine']);
    $pending = Event::factory()->pending()->create();
    $canceled = Event::factory()->create(['status' => EventStatus::Canceled]);
    $duplicate = Event::factory()->create(['duplicate_of_id' => $ok->id]);
    $past = Event::factory()->create(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHours(2)]);

    Livewire::test(ListEvents::class)
        ->assertCanSeeTableRecords([$ok, $pending, $canceled, $duplicate])->assertCanNotSeeTableRecords([$past])
        ->assertTableColumnStateSet('attention', 'OK', $ok)
        ->assertTableColumnStateSet('attention', 'Waiting for review', $pending)
        ->assertTableColumnStateSet('attention', 'Canceled', $canceled)
        ->assertTableColumnStateSet('attention', 'Duplicate of Fine', $duplicate)
        ->set('activeTab', 'review')->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$ok])
        ->set('activeTab', 'duplicates')->assertCanSeeTableRecords([$duplicate])->assertCanNotSeeTableRecords([$ok])
        ->set('activeTab', 'past')->assertCanSeeTableRecords([$past])->assertCanNotSeeTableRecords([$ok]);
});

it('counts events waiting for review in the menu badge', function (): void {
    expect(EventResource::getNavigationBadge())->toBeNull();
    Event::factory()->pending()->count(2)->create();
    expect(EventResource::getNavigationBadge())->toBe('2');
});

it('opens the events list and the edit form', function (): void {
    $event = Event::factory()->create();
    $this->get('/admin/events')->assertOk()->assertSee('Events');
    $this->get("/admin/events/{$event->id}/edit")->assertOk();
});
