<?php

declare(strict_types=1);

use App\Actions\Place\UpdateClaimedPlaceAction;
use App\Enums\ReviewStatus;
use App\Filament\Account\Resources\Events\Pages\ListEvents;
use App\Filament\Account\Resources\MyPlaces\Pages\ListMyPlaces;
use App\Filament\Account\Resources\Photos\Pages\ListPhotos;
use App\Models\Place;
use App\Models\PlaceClaim;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(fn () => Filament::setCurrentPanel(Filament::getPanel('account')));

it('answers 404 on another place\'s edit page in the account', function (): void {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $hers = Place::factory()->create(['name' => 'Alice Grill', 'claimed_by_id' => $alice->id]);
    $his = Place::factory()->create(['name' => 'Bob Cafe', 'claimed_by_id' => $bob->id]);
    $nobodys = Place::factory()->create(['name' => 'Open Diner']);
    $this->actingAs($bob);

    Livewire::test(ListMyPlaces::class)->assertCanSeeTableRecords([$his])->assertCanNotSeeTableRecords([$hers, $nobodys]);
    $this->get("/account/places/{$hers->id}/edit")->assertNotFound();
    $this->get("/account/places/{$nobodys->id}/edit")->assertNotFound();
    $this->get("/account/places/{$his->id}/edit")->assertOk();
    expect(fn () => app(UpdateClaimedPlaceAction::class)->execute($bob, $hers, ['phone' => '555']))->toThrow(AuthorizationException::class);
});

it('lists the member\'s claims with their status', function (): void {
    $member = User::factory()->create();
    PlaceClaim::factory()->create(['user_id' => $member->id, 'place_id' => Place::factory()->create(['name' => 'Waiting Grill'])->id]);
    PlaceClaim::factory()->create(['user_id' => $member->id, 'place_id' => Place::factory()->create(['name' => 'Declined Cafe'])->id, 'status' => ReviewStatus::Rejected, 'review_note' => 'No answer at that number.']);
    PlaceClaim::factory()->create(['place_id' => Place::factory()->create(['name' => 'Someone Else Inn'])->id]);
    $this->actingAs($member);

    $this->get('/account/places')->assertOk()->assertSee('My places')
        ->assertSee('Waiting Grill')->assertSee('Waiting for review')
        ->assertSee('Declined Cafe')->assertSee('Not approved')->assertSee('No answer at that number.')
        ->assertDontSee('Someone Else Inn');
});

it('titles the account lists in sentence case', function (string $page, string $title): void {
    $this->actingAs(User::factory()->create());

    expect(Livewire::test($page)->instance()->getTitle())->toBe($title);
})->with([
    [ListMyPlaces::class, 'My places'],
    [ListEvents::class, 'My events'],
    [ListPhotos::class, 'My photos'],
]);
