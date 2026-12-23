<?php

declare(strict_types=1);

use App\Actions\Event\ApproveEventAction;
use App\Actions\Event\RejectEventAction;
use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Filament\Account\Resources\Events\Pages\EditEvent as MemberEditEvent;
use App\Filament\Admin\Resources\Events\Pages\EditEvent;
use App\Filament\Admin\Resources\Events\Pages\ListEvents;
use App\Filament\Admin\Resources\Members\Pages\ListMembers;
use App\Models\Event;
use App\Models\User;
use App\Notifications\SubmissionReviewed;
use App\Repositories\EventRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('approves or declines a submission with a note to the member', function (): void {
    Notification::fake();
    $member = User::factory()->create();
    $event = Event::factory()->ofMember($member)->pending()->create(['title' => 'Beach Cleanup']);
    $owner = User::factory()->owner()->create();
    $this->actingAs($owner);
    Livewire::test(ListEvents::class)->callTableAction('reject', $event, ['note' => 'Please add the start time.']);
    expect($event->fresh())->review_status->toBe(ReviewStatus::Rejected)->reviewed_at->not->toBeNull()->review_note->toBe('Please add the start time.');
    Notification::assertSentTo($member, SubmissionReviewed::class, fn (SubmissionReviewed $n): bool => ! $n->approved && $n->note === 'Please add the start time.');

    $this->actingAs($member);
    Livewire::test(MemberEditEvent::class, ['record' => $event->id])->fillForm(['start_time' => '19:00'])->call('save')->assertHasNoFormErrors();
    expect($event->fresh())->review_status->toBe(ReviewStatus::Pending)->review_note->toBeNull();

    $this->actingAs($owner);
    Livewire::test(ListEvents::class)->callTableAction('approve', $event);
    expect(app(EventRepository::class)->listed()->whereKey($event->id)->exists())->toBeTrue();
    Notification::assertSentTo($member, SubmissionReviewed::class, fn (SubmissionReviewed $n): bool => $n->approved && $n->url === route('events.show', $event->slug));
});

it('offers the review actions only on waiting events, also on the edit page', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $pending = Event::factory()->ofMember(User::factory()->create())->pending()->create();
    $approved = Event::factory()->create();
    Livewire::test(ListEvents::class)->assertTableActionVisible('approve', $pending)->assertTableActionHidden('approve', $approved)
        ->assertTableActionHidden('reject', $approved);
    Livewire::test(EditEvent::class, ['record' => $pending->id])->callAction('approve');
    expect($pending->fresh()->review_status)->toBe(ReviewStatus::Approved);
});

it('marks duplicates and refreshes the site when it approves', function (): void {
    EventFacade::fake([SiteContentChanged::class]);
    $owners = Event::factory()->create(['title' => 'Sunset Concert Series', 'starts_at' => now()->addDays(3)->setTime(23, 0), 'ends_at' => now()->addDays(3)->setTime(23, 0)->addHours(2)]);
    $copy = Event::factory()->ofMember(User::factory()->create())->pending()->create([
        'title' => 'Sunset Concert Series', 'town_id' => $owners->town_id, 'starts_at' => $owners->starts_at, 'ends_at' => $owners->ends_at,
    ]);
    app(ApproveEventAction::class)->execute($copy);
    expect($copy->fresh()->duplicate_of_id)->toBe($owners->id);
    EventFacade::assertDispatched(SiteContentChanged::class);
});

it('keeps the note short and writes the mails', function (): void {
    $event = Event::factory()->ofMember(User::factory()->create())->pending()->create();
    expect(fn () => app(RejectEventAction::class)->execute($event, str_repeat('a', 501)))->toThrow(ValidationException::class);

    $live = (new SubmissionReviewed('event', 'Beach Cleanup', true, null, 'https://example.test/events/x'))->toMail(User::factory()->make());
    $declined = (new SubmissionReviewed('event', 'Beach Cleanup', false, 'Please add the start time.', null))->toMail(User::factory()->make());
    $plain = (new SubmissionReviewed('photo', 'Pier', false, null, null))->toMail(User::factory()->make());
    expect(new SubmissionReviewed('event', 'x', true, null, null))->toBeInstanceOf(ShouldQueue::class)
        ->and($live->subject)->toBe('Your event is live: Beach Cleanup')->and($live->actionText)->toBe('See it on LiveEmeraldCoast')->and($live->actionUrl)->toBe('https://example.test/events/x')
        ->and($declined->subject)->toBe("Your event wasn't approved: Beach Cleanup")->and($declined->introLines)->toContain('Note from the editor: Please add the start time.')
        ->and($plain->subject)->toBe("Your photo wasn't approved: Pier")->and(collect($plain->introLines)->implode(' '))->not->toContain('Note from the editor');
});

it('counts each member\'s events in the members list', function (): void {
    $member = User::factory()->create();
    Event::factory()->ofMember($member)->count(2)->create();
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListMembers::class)->assertTableColumnStateSet('submitted_events_count', 2, $member);
});
