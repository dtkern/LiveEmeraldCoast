<?php

declare(strict_types=1);

use App\Enums\PlaceKind;
use App\Filament\Admin\Resources\Places\Pages\CreatePlace;
use App\Filament\Admin\Resources\Places\Pages\EditPlace;
use App\Filament\Admin\Resources\Places\Pages\ListPlaces;
use App\Filament\Admin\Resources\Places\PlaceResource;
use App\Models\Place;
use App\Models\Town;
use App\Models\User;
use Filament\Actions\Action;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('locks what the owner changes on an OpenStreetMap place, and unlocks it', function (): void {
    $place = Place::factory()->create(['name' => 'Shrimp Shack']);
    Livewire::test(EditPlace::class, ['record' => $place->id])->fillForm(['name' => "Captain's Shrimp Shack", 'phone' => '+1 850 555 0100'])
        ->call('save')->assertHasNoFormErrors();
    expect($place->fresh())->name->toBe("Captain's Shrimp Shack")->locked_fields->toBe(['name', 'phone']);
    Livewire::test(EditPlace::class, ['record' => $place->id])->callAction('unlock');
    expect($place->fresh()->locked_fields)->toBeNull();
});

it('lets the owner add their own place, with no OpenStreetMap id and the town\'s center', function (): void {
    $town = Town::factory()->create(['slug' => 'destin', 'latitude' => 30.3935, 'longitude' => -86.4958]);
    Livewire::test(CreatePlace::class)->fillForm(['name' => 'Pop-up Oyster Bar', 'kind' => PlaceKind::Bar->value, 'town_id' => $town->id])
        ->call('create')->assertHasNoFormErrors();
    expect(Place::where('name', 'Pop-up Oyster Bar')->first())
        ->osm_id->toBeNull()->category->value->toBe('eat')->slug->toBe('pop-up-oyster-bar-destin')->latitude->toBe('30.3935000');
    $own = Place::where('name', 'Pop-up Oyster Bar')->first();
    Livewire::test(EditPlace::class, ['record' => $own->id])->fillForm(['phone' => '+1 850 555 0199'])->call('save');
    expect($own->fresh()->locked_fields)->toBeNull();
});

it('refuses a website that is not http(s)', function (): void {
    $place = Place::factory()->create();
    Livewire::test(EditPlace::class, ['record' => $place->id])->fillForm(['website' => 'javascript:alert(1)'])
        ->call('save')->assertHasFormErrors(['website']);
});

it('lists places with what needs the owner\'s attention', function (): void {
    $missing = Place::factory()->create(['missing_since' => now()]);
    $reported = Place::factory()->create(['hidden_by_reports_at' => now()]);
    $ok = Place::factory()->ownerMade()->create();
    Livewire::test(ListPlaces::class)->assertCanSeeTableRecords([$missing, $reported, $ok])
        ->assertSee('Missing from OpenStreetMap')->assertSee('Hidden by reports')->assertSee('Owner')
        ->filterTable('attention', 'reported')->assertCanSeeTableRecords([$reported])->assertCanNotSeeTableRecords([$missing, $ok]);
    expect(PlaceResource::getNavigationGroup())->toBe('Guide');
});

it('is the owner\'s only', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get(PlaceResource::getUrl())->assertForbidden();
});

it('says unlocking also gives back the managing business\'s changes', function (): void {
    $business = User::factory()->create(['name' => 'Harbor Grill Co']);
    $place = Place::factory()->create(['claimed_by_id' => $business->id, 'locked_fields' => ['phone']]);

    Livewire::test(EditPlace::class, ['record' => $place->id])
        ->assertActionExists('unlock', fn (Action $action): bool => str_contains((string) $action->getModalDescription(), "Harbor Grill Co's"));
});
