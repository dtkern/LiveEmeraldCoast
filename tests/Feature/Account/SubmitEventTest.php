<?php

declare(strict_types=1);

use App\Actions\Event\SubmitEventAction;
use App\Actions\Event\UpdateSubmittedEventAction;
use App\Actions\Event\WithdrawEventAction;
use App\Data\PageContext;
use App\Enums\MediaSource;
use App\Enums\ReviewStatus;
use App\Filament\Account\Pages\Home;
use App\Filament\Account\Resources\Events\Pages\CreateEvent;
use App\Filament\Account\Resources\Events\Pages\EditEvent;
use App\Models\Area;
use App\Models\Event;
use App\Models\Town;
use App\Models\User;
use App\Repositories\EventRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00', 'UTC'));
    $this->destin = Town::where('slug', 'destin')->value('id');
});

/**
 * @return array<string, mixed>
 */
function memberEventData(array $overrides = []): array
{
    return [
        'title' => 'Beach Cleanup', 'date' => '2027-01-15', 'start_time' => '18:00', 'venue_name' => 'Henderson Beach',
        'town_id' => Town::where('slug', 'destin')->value('id'), 'description' => 'Bring gloves.', 'url' => 'https://example.test/cleanup',
        ...$overrides,
    ];
}

it('sends a member\'s event to review, in coast time', function (): void {
    $member = User::factory()->create(['name' => 'Sandy Toes']);
    $this->actingAs($member);
    Livewire::test(CreateEvent::class)->fillForm(memberEventData())->call('create')->assertHasNoFormErrors();
    $event = Event::where('title', 'Beach Cleanup')->first();
    expect($event)->review_status->toBe(ReviewStatus::Pending)
        ->starts_at->toDateTimeString()->toBe('2027-01-16 00:00:00')->submitted_by_id->toBe($member->id)
        ->end_is_estimated->toBeTrue()->reviewed_at->toBeNull()
        ->latitude->toBe(Town::find($this->destin)->latitude)
        ->slug->toBe('beach-cleanup-2027-01-15')
        ->and(app(EventRepository::class)->listed()->where('title', 'Beach Cleanup')->exists())->toBeFalse();
});

it('lets a trusted member skip the queue', function (): void {
    $member = User::factory()->trusted()->create();
    $event = app(SubmitEventAction::class)->execute($member, memberEventData(), null);
    expect($event->review_status)->toBe(ReviewStatus::Approved)->and($event->reviewed_at)->not->toBeNull()
        ->and(app(EventRepository::class)->listed()->whereKey($event->id)->exists())->toBeTrue();
});

it('takes an all-day event over several days and an end time', function (): void {
    $member = User::factory()->create();
    $fair = app(SubmitEventAction::class)->execute($member, memberEventData(['title' => 'Fair', 'is_all_day' => true, 'start_time' => null, 'end_date' => '2027-01-17']), null);
    $show = app(SubmitEventAction::class)->execute($member, memberEventData(['title' => 'Show', 'end_time' => '20:30']), null);
    expect($fair)->is_all_day->toBeTrue()->starts_at->toDateTimeString()->toBe('2027-01-15 06:00:00')->ends_at->toDateTimeString()->toBe('2027-01-18 05:59:59')
        ->and($show)->ends_at->toDateTimeString()->toBe('2027-01-16 02:30:00')->end_is_estimated->toBeFalse();
});

it('refuses a past date, a missing start time, an end before the start and a script link', function (array $overrides, string $field): void {
    expect(fn () => app(SubmitEventAction::class)->execute(User::factory()->create(), memberEventData($overrides), null))
        ->toThrow(ValidationException::class);
    try {
        app(SubmitEventAction::class)->execute(User::factory()->create(), memberEventData($overrides), null);
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toContain($field);
    }
})->with([
    'past date' => [['date' => '2027-01-01'], 'date'],
    'no start time' => [['start_time' => null], 'start_time'],
    'end before start' => [['end_time' => '17:00'], 'end_time'],
    'script link' => [['url' => 'javascript:alert(1)'], 'url'],
    'no venue' => [['venue_name' => ''], 'venue_name'],
    'no description' => [['description' => ''], 'description'],
    'hidden town' => [fn (): array => ['town_id' => Town::factory()->create(['is_visible' => false])->id], 'town_id'],
]);

it('shows the link message on the form', function (): void {
    $this->actingAs(User::factory()->create());
    Livewire::test(CreateEvent::class)->fillForm(memberEventData(['url' => 'javascript:alert(1)']))->call('create')
        ->assertHasFormErrors(['url']);
    expect(Event::count())->toBe(0);
});

it('stores the photo as the member\'s, credited to their display name', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->travelBack();
    $member = User::factory()->create(['name' => 'Sandy Toes']);
    $this->actingAs($member);
    Livewire::test(CreateEvent::class)->fillForm(memberEventData([
        'date' => now()->addDays(3)->format('Y-m-d'),
        'photo' => UploadedFile::fake()->createWithContent('a.png', file_get_contents(fixture('images/transparent.png'))),
    ]))->call('create')->assertHasNoFormErrors();
    $image = Event::where('title', 'Beach Cleanup')->first()->image;
    expect($image)->source->toBe(MediaSource::Member)->credit->toBe('Sandy Toes')->alt->toBe('Beach Cleanup')
        ->and(Storage::disk('local')->allFiles('member-uploads'))->toBe([]);
});

it('limits a member to ten events a day', function (): void {
    $member = User::factory()->create();
    Event::factory()->ofMember($member)->pending()->count(10)->create(['created_at' => now()->subHours(20)]);
    Event::factory()->ofMember($member)->pending()->create(['created_at' => now()->subHours(25)]);
    expect(fn () => app(SubmitEventAction::class)->execute($member, memberEventData(), null))
        ->toThrow(ValidationException::class, 'You can share up to 10 events a day. Please try again tomorrow.');
});

it('sends an edited event back to review and clears the note', function (): void {
    $member = User::factory()->create();
    $event = Event::factory()->ofMember($member)->create(['review_status' => ReviewStatus::Rejected, 'review_note' => 'Add the start time.', 'slug' => 'kept-slug']);
    $this->actingAs($member);
    Livewire::test(EditEvent::class, ['record' => $event->id])
        ->assertSchemaStateSet(['title' => $event->title])
        ->fillForm(['title' => 'Better title', 'start_time' => '19:00'])->call('save')->assertHasNoFormErrors();
    expect($event->fresh())->review_status->toBe(ReviewStatus::Pending)->review_note->toBeNull()->title->toBe('Better title')->slug->toBe('kept-slug');
});

it('keeps an approved event read-only and lets a member withdraw only a pending one', function (): void {
    $member = User::factory()->create();
    $approved = Event::factory()->ofMember($member)->create();
    $pending = Event::factory()->ofMember($member)->pending()->create();
    expect(fn () => app(UpdateSubmittedEventAction::class)->execute($member, $approved, memberEventData(), null))->toThrow(AuthorizationException::class)
        ->and(fn () => app(WithdrawEventAction::class)->execute($member, $approved))->toThrow(AuthorizationException::class);
    $this->actingAs($member);
    Livewire::test(EditEvent::class, ['record' => $approved->id])->assertSchemaStateSet(['title' => $approved->title])
        ->assertDontSee('Send for review')->assertActionHidden('withdraw')->assertFormFieldDisabled('title');
    Livewire::test(EditEvent::class, ['record' => $pending->id])->assertSee('Send for review')->assertFormFieldEnabled('title');
    Livewire::test(EditEvent::class, ['record' => $pending->id])->callAction('withdraw');
    expect(Event::find($pending->id))->toBeNull()->and(Event::find($approved->id))->not->toBeNull();
});

it('asks visitors to share an event', function (): void {
    $create = route('filament.account.resources.events.create');
    $this->get('/events?area=pensacola')->assertSee('No upcoming events are listed here yet.')->assertSee('Know of an event? Share it')->assertSee('href="'.$create.'"', false);
    $this->get('/events?area=pensacola')->assertSee('Share an event');
    expect(renderLiveSection('events_in_area', 'list', [], new PageContext(null, Area::where('slug', 'pensacola')->first())))
        ->toContain('Know of an event? Share it')->toContain($create);
    $this->actingAs(User::factory()->create());
    Livewire::test(Home::class)->assertSee('Share an event')->assertSee($create);
});

it('refuses an event photo path typed into the upload state, and leaves that file alone', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    Storage::disk('local')->put('member-uploads/victim.png', (string) file_get_contents(fixture('images/transparent.png')));
    Storage::disk('local')->put('secret/other.png', (string) file_get_contents(fixture('images/transparent.png')));
    $this->actingAs(User::factory()->create());

    foreach (['member-uploads/victim.png', 'member-uploads/../secret/other.png'] as $path) {
        Livewire::test(CreateEvent::class)->fillForm(memberEventData())->set('data.photo', ['x' => $path])
            ->call('create')->assertHasFormErrors(['photo']);
    }

    expect(Event::count())->toBe(0)
        ->and(Storage::disk('local')->exists('member-uploads/victim.png'))->toBeTrue()
        ->and(Storage::disk('local')->exists('secret/other.png'))->toBeTrue();
});

it('counts withdrawn events toward the daily limit', function (): void {
    $member = User::factory()->create();

    foreach (range(1, 10) as $i) {
        $event = app(SubmitEventAction::class)->execute($member, memberEventData(), null);

        if ($i <= 5) {
            app(WithdrawEventAction::class)->execute($member, $event);
        }
    }

    expect(fn () => app(SubmitEventAction::class)->execute($member, memberEventData(), null))
        ->toThrow(ValidationException::class, 'You can share up to 10 events a day. Please try again tomorrow.');
});

it('lets a member share again a day after their last submissions', function (): void {
    $member = User::factory()->create();
    foreach (range(1, 10) as $i) {
        app(WithdrawEventAction::class)->execute($member, app(SubmitEventAction::class)->execute($member, memberEventData(), null));
    }

    $this->travel(25)->hours();

    expect(app(SubmitEventAction::class)->execute($member, memberEventData(), null))->toBeInstanceOf(Event::class);
});

it('does not count a refused submission toward the daily limit', function (): void {
    $member = User::factory()->create();

    foreach (range(1, 3) as $i) {
        try {
            app(SubmitEventAction::class)->execute($member, memberEventData(['end_time' => '17:00']), null);
        } catch (ValidationException) {
        }
    }

    foreach (range(1, 10) as $i) {
        app(SubmitEventAction::class)->execute($member, memberEventData(), null);
    }

    expect(Event::count())->toBe(10);
});
