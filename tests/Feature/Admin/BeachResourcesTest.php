<?php

declare(strict_types=1);

use App\Actions\Beach\SaveBeachAction;
use App\Actions\BeachAccessPoint\SaveAccessPointAction;
use App\Enums\County;
use App\Filament\Admin\Resources\BeachAccessPoints\Pages\CreateBeachAccessPoint;
use App\Filament\Admin\Resources\BeachAccessPoints\Pages\EditBeachAccessPoint;
use App\Filament\Admin\Resources\BeachAccessPoints\Pages\ListBeachAccessPoints;
use App\Filament\Admin\Resources\Beaches\Pages\CreateBeach;
use App\Filament\Admin\Resources\Beaches\Pages\EditBeach;
use App\Filament\Admin\Resources\Beaches\Pages\ListBeaches;
use App\Filament\Admin\Resources\Beaches\RelationManagers\AccessPointsRelationManager;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Models\Town;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('reassigns the points when the owner widens a beach', function (): void {
    $beach = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50, 'assign_radius_miles' => 1.0]);
    $point = BeachAccessPoint::factory()->create(['latitude' => 30.39, 'longitude' => -86.52]);

    $this->get('/admin/beaches/'.$beach->id.'/edit')->assertOk();
    Livewire::test(EditBeach::class, ['record' => $beach->getRouteKey()])
        ->fillForm(['assign_radius_miles' => 2])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($point->fresh()->beach_id)->toBe($beach->id);
});

it('creates a beach and links it to the nearest stations', function (): void {
    $town = Town::factory()->create();

    Livewire::test(CreateBeach::class)
        ->fillForm(['name' => 'Wayside Park', 'slug' => 'wayside-park', 'town_id' => $town->id, 'county' => County::Okaloosa->value, 'latitude' => 30.40, 'longitude' => -86.60, 'assign_radius_miles' => 0.5])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Beach::where('slug', 'wayside-park')->first())->tide_station->toBe('8729547')->uv_zip->toBe('32548');
});

it('saves the numeric station ids the dashboard\'s selects send', function (): void {
    $beach = Beach::factory()->create(['tide_station' => '8729678', 'water_temp_station' => '8729840', 'uv_zip' => '32566']);

    $saved = app(SaveBeachAction::class)->execute($beach, ['assign_radius_miles' => 2.5, 'tide_station' => 8729678, 'water_temp_station' => 8729840, 'uv_zip' => 32566]);

    expect($saved->tide_station)->toBe('8729678')
        ->and($saved->water_temp_station)->toBe('8729840')
        ->and($saved->uv_zip)->toBe('32566')
        ->and((float) $saved->assign_radius_miles)->toBe(2.5);
});

it('unlinks a moved beach from NWS so the next weather run links it again', function (): void {
    $moved = Beach::factory()->linked()->create(['latitude' => 29.94, 'longitude' => -85.41, 'nws_linked_at' => now()]);
    $renamed = Beach::factory()->linked()->create(['latitude' => 30.39, 'longitude' => -86.50, 'nws_linked_at' => now()]);

    app(SaveBeachAction::class)->execute($moved, ['latitude' => 29.9445, 'longitude' => -85.4135]);
    app(SaveBeachAction::class)->execute($renamed, ['name' => 'Renamed Beach', 'latitude' => '30.3900000', 'longitude' => -86.5]);

    expect($moved->fresh())->nws_linked_at->toBeNull()->nws_zone->toBeNull()->nws_office->toBeNull()->nws_grid_x->toBeNull()->nws_station->toBeNull()
        ->and($renamed->fresh())->nws_linked_at->not->toBeNull()->nws_zone->toBe('FLZ206');
});

it('assigns a point whose beach the owner empties to the beach it falls in, unlocked', function (): void {
    $around = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50, 'assign_radius_miles' => 1.0]);
    $chosen = Beach::factory()->create(['latitude' => 30.30, 'longitude' => -87.30]);
    $imported = BeachAccessPoint::factory()->fdep('X9')->for($chosen)->create(['latitude' => 30.39, 'longitude' => -86.501, 'locked_fields' => ['beach_id', 'name']]);
    $owner = BeachAccessPoint::factory()->owner()->for($chosen)->create(['latitude' => 30.39, 'longitude' => -86.502, 'locked_fields' => ['beach_id']]);

    app(SaveAccessPointAction::class)->execute($imported, ['beach_id' => '']);
    app(SaveAccessPointAction::class)->execute($owner, ['beach_id' => null]);

    expect($imported->fresh())->beach_id->toBe($around->id)->locked_fields->toBe(['name'])
        ->and($owner->fresh())->beach_id->toBe($around->id)->locked_fields->toBe([]);
});

it('refuses a beach off the coast or with a bad slug', function (array $data): void {
    app(SaveBeachAction::class)->execute(null, $data + [
        'name' => 'X', 'slug' => 'x-beach', 'town_id' => Town::factory()->create()->id, 'county' => County::Bay->value, 'latitude' => 30.1, 'longitude' => -85.6,
    ]);
})->with([
    'north of the coast' => [['latitude' => 33.0]],
    'in Texas' => [['longitude' => -95.0]],
    'bad slug' => [['slug' => 'Not A Slug']],
    'unknown station' => [['tide_station' => '0000000']],
    'huge radius' => [['assign_radius_miles' => 25]],
])->throws(ValidationException::class);

it('merges a beach from the table', function (): void {
    [$from, $into] = Beach::factory()->count(2)->create();

    Livewire::test(ListBeaches::class)
        ->assertCanSeeTableRecords([$from, $into])
        ->callTableAction('merge', $from, ['into_id' => $into->id])
        ->assertHasNoTableActionErrors();

    expect($from->fresh()->merged_into_id)->toBe($into->id);
});

it('reassigns every point from the list', function (): void {
    $beach = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50]);
    BeachAccessPoint::factory()->count(2)->create(['latitude' => 30.39, 'longitude' => -86.50]);

    Livewire::test(ListBeaches::class)->callAction('reassign')->assertNotified('2 access points moved.');

    expect($beach->allAccessPoints()->count())->toBe(2);
});

it('lists a beach\'s access points', function (): void {
    $beach = Beach::factory()->create();
    $points = BeachAccessPoint::factory()->count(2)->for($beach)->create();

    Livewire::test(AccessPointsRelationManager::class, ['ownerRecord' => $beach, 'pageClass' => EditBeach::class])
        ->assertCanSeeTableRecords($points);
});

it('names every cell of an access point row, unknown amenities included', function (): void {
    $beach = Beach::factory()->create();
    BeachAccessPoint::factory()->for($beach)->create(['has_parking' => null, 'has_restrooms' => null]);

    $html = Livewire::test(AccessPointsRelationManager::class, ['ownerRecord' => $beach, 'pageClass' => EditBeach::class])
        ->assertSee('Unknown')
        ->assertSee('Attention')
        ->html();

    expect($html)->toMatch('/>\s*OK\s*</');
});

it('shows what the import keeps and lets it update the point again', function (): void {
    $point = BeachAccessPoint::factory()->fdep('34SR008000')->locked(['name', 'has_restrooms'])->create();

    $this->get('/admin/beach-access-points/'.$point->id.'/edit')->assertOk();
    Livewire::test(EditBeachAccessPoint::class, ['record' => $point->getRouteKey()])
        ->assertSee('Imported from Florida DEP (34SR008000). Your changes to name and restrooms are kept.')
        ->callAction('unlock');

    expect($point->fresh()->locked_fields)->toBeEmpty();
});

it('edits an imported point and locks what changed', function (): void {
    $point = BeachAccessPoint::factory()->walton('w-1')->create(['has_showers' => null]);

    Livewire::test(EditBeachAccessPoint::class, ['record' => $point->getRouteKey()])
        ->fillForm(['has_showers' => 1])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($point->fresh())->has_showers->toBeTrue()->locked_fields->toBe(['has_showers']);
});

it('creates an owner point', function (): void {
    Livewire::test(CreateBeachAccessPoint::class)
        ->fillForm(['name' => 'Harbor steps', 'county' => County::Okaloosa->value, 'latitude' => 30.39, 'longitude' => -86.50])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(BeachAccessPoint::where('name', 'Harbor steps')->value('source')?->value)->toBe('owner');
});

it('lists the access points with what needs attention', function (): void {
    $beach = Beach::factory()->create(['name' => 'Crystal Beach']);
    $original = BeachAccessPoint::factory()->for($beach)->create(['name' => 'Crystal Beach Wayside']);
    $unassigned = BeachAccessPoint::factory()->create(['name' => 'Lonely steps']);
    $missing = BeachAccessPoint::factory()->missing()->create();
    $duplicate = BeachAccessPoint::factory()->create(['duplicate_of_id' => $original->id]);

    $this->get('/admin/beach-access-points')->assertOk();
    Livewire::test(ListBeachAccessPoints::class)
        ->assertCanSeeTableRecords([$original, $unassigned, $missing, $duplicate])
        ->assertSee('Not assigned')
        ->assertSee('Missing from source')
        ->assertSee('Duplicate of Crystal Beach Wayside')
        ->filterTable('unassigned')
        ->assertCanSeeTableRecords([$unassigned])
        ->assertCanNotSeeTableRecords([$original]);
});

it('loads the duplicate names of the access point list in one query', function (): void {
    $original = BeachAccessPoint::factory()->create(['name' => 'Crystal Beach Wayside']);
    BeachAccessPoint::factory()->count(4)->create(['duplicate_of_id' => $original->id]);
    DB::enableQueryLog();

    Livewire::test(ListBeachAccessPoints::class)->assertSee('Duplicate of Crystal Beach Wayside');

    $lookups = array_filter(DB::getQueryLog(), fn (array $query): bool => preg_match('/from `beach_access_points` where `beach_access_points`.`id` (=|in)/', $query['query']) === 1);
    expect($lookups)->toHaveCount(1);
});
