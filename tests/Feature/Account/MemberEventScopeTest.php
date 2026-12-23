<?php

declare(strict_types=1);

use App\Actions\Event\UpdateSubmittedEventAction;
use App\Actions\Event\WithdrawEventAction;
use App\Filament\Account\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

it('keeps each member to their own submissions', function (): void {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $hers = Event::factory()->ofMember($alice)->pending()->create(['title' => 'Alice event']);
    $his = Event::factory()->ofMember($bob)->pending()->create(['title' => 'Bob event']);
    $owners = Event::factory()->create(['title' => 'Owner event']);
    $this->actingAs($bob);
    Livewire::test(ListEvents::class)->assertCanSeeTableRecords([$his])->assertCanNotSeeTableRecords([$hers, $owners]);
    $this->get("/account/events/{$hers->id}/edit")->assertNotFound();
    $this->get("/account/events/{$his->id}/edit")->assertOk();
    expect(fn () => app(UpdateSubmittedEventAction::class)->execute($bob, $hers, ['title' => 'Mine now'], null))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(WithdrawEventAction::class)->execute($bob, $hers))->toThrow(AuthorizationException::class);
});

it('shows each submission\'s status and the editor\'s note', function (): void {
    $member = User::factory()->create();
    $live = Event::factory()->ofMember($member)->create(['title' => 'Live one']);
    $declined = Event::factory()->ofMember($member)->create(['review_status' => 'rejected', 'review_note' => 'Please add the start time.']);
    $this->actingAs($member);
    Livewire::test(ListEvents::class)
        ->assertTableColumnFormattedStateSet('review_status', 'Live', $live)
        ->assertTableColumnFormattedStateSet('review_status', 'Not approved', $declined)
        ->assertTableColumnStateSet('review_note', 'Please add the start time.', $declined)
        ->assertSee(route('events.show', $live->slug));
    $this->get('/account/events')->assertOk()->assertSee('My events');
});
