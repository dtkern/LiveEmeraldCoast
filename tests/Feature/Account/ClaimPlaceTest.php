<?php

declare(strict_types=1);

use App\Actions\Place\UpdateClaimedPlaceAction;
use App\Actions\PlaceClaim\ApprovePlaceClaimAction;
use App\Actions\PlaceClaim\ClaimPlaceAction;
use App\Actions\PlaceClaim\RejectPlaceClaimAction;
use App\Actions\PlaceClaim\StopManagingPlaceAction;
use App\Data\PlaceData;
use App\Enums\MediaSource;
use App\Enums\PlaceKind;
use App\Enums\ReviewStatus;
use App\Filament\Account\Resources\MyPlaces\Pages\ClaimPlace;
use App\Filament\Account\Resources\MyPlaces\Pages\EditMyPlace;
use App\Filament\Admin\Resources\PlaceClaims\Pages\ListPlaceClaims;
use App\Filament\Admin\Resources\PlaceClaims\PlaceClaimResource;
use App\Filament\Admin\Resources\Places\Pages\EditPlace;
use App\Models\Place;
use App\Models\PlaceClaim;
use App\Models\User;
use App\Notifications\PlaceManagementEnded;
use App\Notifications\SubmissionReviewed;
use App\Services\Places\PlaceSync;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    Notification::fake();
});

function claimedPlace(User $member, array $attributes = []): Place
{
    return Place::factory()->create(['name' => 'Harbor Grill', 'opening_hours' => 'Mo-Su 11:00-21:00', 'claimed_by_id' => $member->id, ...$attributes]);
}

it('takes a claim from the account and lets the owner approve it', function (): void {
    $member = User::factory()->create(['name' => 'Pat Harbor']);
    $place = Place::factory()->create(['name' => 'Harbor Grill']);
    Filament::setCurrentPanel(Filament::getPanel('account'));
    $this->actingAs($member);

    $this->get("/account/places/claim/{$place->slug}")->assertOk()->assertSee('Harbor Grill')->assertSee('Your role at the business');
    Livewire::test(ClaimPlace::class, ['place' => $place->slug])
        ->fillForm(['role' => 'Owner', 'contact' => '(850) 555-0100'])
        ->call('claim')
        ->assertHasNoFormErrors();

    $claim = PlaceClaim::sole();
    expect($claim)->status->toBe(ReviewStatus::Pending)->role->toBe('Owner')->contact->toBe('(850) 555-0100')
        ->and(PlaceClaimResource::getNavigationBadge())->toBe('1');

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListPlaceClaims::class)
        ->assertCanSeeTableRecords([$claim])
        ->assertTableColumnStateSet('contact', '(850) 555-0100', $claim)
        ->callTableAction('approve', $claim);

    expect($place->fresh()->claimed_by_id)->toBe($member->id)
        ->and($claim->fresh()->status)->toBe(ReviewStatus::Approved);
    Notification::assertSentTo($member, SubmissionReviewed::class, fn (SubmissionReviewed $mail): bool => $mail->kind === 'claim' && $mail->approved
        && $mail->toMail($member)->subject === 'You now manage Harbor Grill');
});

it('sends signed-out visitors to log in first', function (): void {
    $place = Place::factory()->create();

    $this->get("/account/places/claim/{$place->slug}")->assertRedirect('/account/login');
});

it('answers 404 for a claim on a place that is not listed', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('account'));
    $this->actingAs(User::factory()->create());

    $this->get('/account/places/claim/'.Place::factory()->create(['is_visible' => false])->slug)->assertNotFound();
    $this->get('/account/places/claim/no-such-place')->assertNotFound();
});

it('refuses a second claim and a claim on a managed page', function (): void {
    $member = User::factory()->create();
    $place = Place::factory()->create();
    app(ClaimPlaceAction::class)->execute($member, $place, 'Owner', 'owner@harbor.test');

    expect(fn () => app(ClaimPlaceAction::class)->execute($member, $place, 'Owner', 'owner@harbor.test'))
        ->toThrow(ValidationException::class, "You've already asked to manage this page.");

    $managed = claimedPlace(User::factory()->create());
    expect(fn () => app(ClaimPlaceAction::class)->execute($member, $managed, 'Manager', 'm@harbor.test'))
        ->toThrow(ValidationException::class, 'This page is already managed by its business.');
});

it('refuses an empty or overlong role or contact', function (string $role, string $contact): void {
    expect(fn () => app(ClaimPlaceAction::class)->execute(User::factory()->create(), Place::factory()->create(), $role, $contact))
        ->toThrow(ValidationException::class);
})->with([
    ['', 'owner@harbor.test'],
    ['Owner', ' '],
    [str_repeat('a', 121), 'owner@harbor.test'],
    ['Owner', str_repeat('a', 161)],
]);

it('rejects the other waiting claims when one is approved, and tells a rejected member why', function (): void {
    $place = Place::factory()->create(['name' => 'Harbor Grill']);
    $first = app(ClaimPlaceAction::class)->execute(User::factory()->create(), $place, 'Owner', 'a@harbor.test');
    $second = app(ClaimPlaceAction::class)->execute($other = User::factory()->create(), $place, 'Cook', 'b@harbor.test');

    app(ApprovePlaceClaimAction::class)->execute($first);

    expect($second->fresh()->status)->toBe(ReviewStatus::Rejected);

    $third = PlaceClaim::factory()->create(['place_id' => Place::factory()->create(['name' => 'Morning Cup'])->id, 'user_id' => $other->id]);
    app(RejectPlaceClaimAction::class)->execute($third, 'We could not reach that number.');

    expect($third->fresh())->status->toBe(ReviewStatus::Rejected)->review_note->toBe('We could not reach that number.');
    Notification::assertSentTo($other, SubmissionReviewed::class, fn (SubmissionReviewed $mail): bool => ! $mail->approved
        && $mail->note === 'We could not reach that number.'
        && $mail->toMail($other)->subject === "Your claim wasn't approved: Morning Cup");
});

it('lets an approved claimant edit hours, phone and website, kept through the next import', function (): void {
    $member = User::factory()->create();
    $place = claimedPlace($member, ['osm_type' => 'node', 'osm_id' => 4242, 'kind' => PlaceKind::Restaurant]);

    app(UpdateClaimedPlaceAction::class)->execute($member, $place, [
        'opening_hours' => 'Mo-Su 07:00-22:00',
        'phone' => '(850) 555-0199',
        'website' => 'https://harborgrill.test',
        'description' => "Fresh catch daily.\n\nOn the harbor.",
    ]);

    $place->refresh();
    expect($place)->opening_hours->toBe('Mo-Su 07:00-22:00')->phone->toBe('(850) 555-0199')->website->toBe('https://harborgrill.test')
        ->and($place->locked_fields)->toContain('opening_hours', 'phone', 'website', 'description');
    $this->get("/places/{$place->slug}")->assertSee('Hours: Mo-Su 07:00-22:00')->assertSee('Fresh catch daily.');

    app(PlaceSync::class)->sync([new PlaceData(
        osmType: 'node', osmId: 4242, kind: PlaceKind::Restaurant, name: 'Harbor Grill', cuisine: null, brand: null, address: null, city: null,
        phone: '(850) 555-0000', website: 'https://old.test', openingHours: 'Mo-Fr 11:00-14:00', wikidata: null,
        latitude: (float) $place->latitude, longitude: (float) $place->longitude,
    )]);

    expect($place->fresh())->opening_hours->toBe('Mo-Su 07:00-22:00')->phone->toBe('(850) 555-0199')->website->toBe('https://harborgrill.test');
});

it('stores the claimant\'s photo as a member picture credited to them', function (): void {
    Storage::fake('public');
    $member = User::factory()->create(['name' => 'Pat Harbor']);
    $place = claimedPlace($member);

    app(UpdateClaimedPlaceAction::class)->execute($member, $place, ['photo' => file_get_contents(base_path('tests/Fixtures/images/landscape.jpg'))]);

    $place->refresh();
    expect($place->mainPhoto)->source->toBe(MediaSource::Member)->credit->toBe('Pat Harbor')
        ->and($place->locked_fields)->toContain('main_media_id');
});

it('refuses a website that is not a web link and an overlong text', function (array $data): void {
    $member = User::factory()->create();

    expect(fn () => app(UpdateClaimedPlaceAction::class)->execute($member, claimedPlace($member), $data))->toThrow(ValidationException::class);
})->with([
    [['website' => 'javascript:alert(1)']],
    [['phone' => str_repeat('1', 41)]],
    [['opening_hours' => str_repeat('a', 256)]],
    [['description' => str_repeat('a', 2001)]],
]);

it('edits a claimed place from the account form', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    $member = User::factory()->create();
    $place = claimedPlace($member);
    Filament::setCurrentPanel(Filament::getPanel('account'));
    $this->actingAs($member);

    Livewire::test(EditMyPlace::class, ['record' => $place->getRouteKey()])
        ->assertFormSet(['opening_hours' => 'Mo-Su 11:00-21:00'])
        ->fillForm([
            'phone' => '(850) 555-0123',
            'photo' => UploadedFile::fake()->createWithContent('grill.jpg', file_get_contents(base_path('tests/Fixtures/images/landscape.jpg'))),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($place->fresh())->phone->toBe('(850) 555-0123')->main_media_id->not->toBeNull()
        ->and($place->fresh()->locked_fields)->toContain('phone')->not->toContain('opening_hours');
});

it('lets the owner stop a member managing a place, keeping their changes and telling them', function (): void {
    $member = User::factory()->create(['name' => 'Pat Harbor']);
    $place = claimedPlace($member, ['phone' => '(850) 555-0123', 'locked_fields' => ['phone']]);
    $other = Place::factory()->create();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(EditPlace::class, ['record' => $other->getRouteKey()])->assertActionHidden('stopManaging');
    Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
        ->assertActionVisible('stopManaging')
        ->assertActionHasLabel('stopManaging', 'Stop Pat Harbor managing this page')
        ->callAction('stopManaging');

    expect($place->fresh())->claimed_by_id->toBeNull()->phone->toBe('(850) 555-0123')
        ->and($place->fresh()->locked_fields)->toBe(['phone']);
    Notification::assertSentTo($member, PlaceManagementEnded::class, fn (PlaceManagementEnded $mail): bool => $mail->toMail($member)->subject === 'You no longer manage Harbor Grill');

    Filament::setCurrentPanel(Filament::getPanel('account'));
    $this->actingAs($member);
    $this->get("/account/places/{$place->getRouteKey()}/edit")->assertNotFound();
    expect(app(StopManagingPlaceAction::class)->execute($other)->claimed_by_id)->toBeNull();
    Notification::assertSentTimes(PlaceManagementEnded::class, 1);
});
