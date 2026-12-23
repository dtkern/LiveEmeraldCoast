<?php

declare(strict_types=1);

use App\Data\PlaceData;
use App\Enums\PlaceCategory;
use App\Enums\PlaceKind;
use App\Exceptions\SourceException;
use App\Models\Place;
use App\Models\Town;
use App\Repositories\PlaceRepository;
use App\Services\Places\PlaceSync;
use App\Services\Sources\Osm\OverpassPlacesImporter;
use Database\Seeders\AreaSeeder;

beforeEach(fn () => $this->seed(AreaSeeder::class));

function placeData(int $id, string $name, array $overrides = []): PlaceData
{
    return new PlaceData(...[
        'osmType' => 'node',
        'osmId' => $id,
        'kind' => PlaceKind::Restaurant,
        'name' => $name,
        'cuisine' => null,
        'brand' => null,
        'address' => null,
        'city' => 'Panama City Beach',
        'phone' => null,
        'website' => null,
        'openingHours' => null,
        'wikidata' => null,
        'latitude' => 30.18,
        'longitude' => -85.81,
        ...$overrides,
    ]);
}

it('refuses an answer under half of the places on file', function (): void {
    Place::factory()->count(120)->create();
    Http::fake(['overpass-api.de/*' => Http::response(fixtureBody('osm/empty.json'))]);
    expect(fn () => app(OverpassPlacesImporter::class)->import())
        ->toThrow(SourceException::class, 'OpenStreetMap answered 0 places, fewer than half of the 120 on file; nothing was changed.')
        ->and(Place::whereNotNull('missing_since')->count())->toBe(0);
});

it('takes a small answer while few places are on file', function (): void {
    Place::factory()->count(10)->create();
    $result = app(PlaceSync::class)->sync([]);
    expect($result->hidden)->toBe(10)->and(Place::whereNull('missing_since')->count())->toBe(0);
});

it('keeps owner-locked fields and hides what went missing', function (): void {
    $sync = app(PlaceSync::class);
    $sync->sync([placeData(1, 'Shrimp Shack'), placeData(2, 'Gone Grill')]);
    $shack = Place::where('osm_id', 1)->first();
    app(PlaceRepository::class)->update($shack, ['name' => "Captain's Shrimp Shack", 'locked_fields' => ['name']]);

    $result = $sync->sync([placeData(1, 'Shrimp Shack Renamed', ['phone' => '+1 850-555-0100'])]);

    expect($shack->fresh())->name->toBe("Captain's Shrimp Shack")->phone->toBe('+1 850-555-0100')->missing_since->toBeNull()
        ->and(Place::where('osm_id', 2)->first()->missing_since)->not->toBeNull()
        ->and(app(PlaceRepository::class)->listed()->pluck('osm_id')->all())->toBe([1])
        ->and($result)->updated->toBe(1)->hidden->toBe(1)->created->toBe(0);

    $again = $sync->sync([placeData(1, 'Shrimp Shack Renamed', ['phone' => '+1 850-555-0100']), placeData(2, 'Gone Grill')]);
    expect($again)->unchanged->toBe(1)->updated->toBe(1)
        ->and(Place::where('osm_id', 2)->first()->missing_since)->toBeNull();
});

it('changes nothing when the same answer comes twice', function (): void {
    $places = [placeData(1, 'Shrimp Shack', ['cuisine' => ['Seafood', 'American']]), placeData(2, 'Taco Spot')];
    app(PlaceSync::class)->sync($places);
    expect(app(PlaceSync::class)->sync($places))->unchanged->toBe(2)->updated->toBe(0)->created->toBe(0)->hidden->toBe(0);
});

it('gives the slug a number when the name and town repeat', function (): void {
    app(PlaceSync::class)->sync([placeData(1, 'Waffle House'), placeData(2, 'Waffle House')]);
    expect(Place::orderBy('osm_id')->pluck('slug')->all())->toBe(['waffle-house-panama-city-beach', 'waffle-house-panama-city-beach-2']);
});

it('caps the warnings', function (): void {
    $far = array_map(fn (int $i): PlaceData => placeData($i, "Inland {$i}", ['latitude' => 31.5, 'longitude' => -86.0, 'city' => null]), range(1, 30));
    $warnings = app(PlaceSync::class)->sync($far)->warnings;
    expect($warnings)->toHaveCount(20)->and(end($warnings))->toBe('…and 11 more skipped.');
});

it('lists only visible places in visible towns', function (): void {
    $hiddenTown = Town::factory()->hidden()->create();
    $listed = Place::factory()->create();
    Place::factory()->create(['is_visible' => false]);
    Place::factory()->create(['missing_since' => now()]);
    Place::factory()->create(['hidden_by_reports_at' => now()]);
    Place::factory()->create(['town_id' => $hiddenTown->id]);
    expect(app(PlaceRepository::class)->listed()->pluck('id')->all())->toBe([$listed->id])
        ->and(app(PlaceRepository::class)->findListedBySlug($listed->slug)?->id)->toBe($listed->id)
        ->and(app(PlaceRepository::class)->findListedBySlug(Place::where('is_visible', false)->value('slug')))->toBeNull();
});

it('finds listed places of a category nearby, nearest first', function (): void {
    $town = Town::where('slug', 'seaside')->first();
    $near = Place::factory()->create(['town_id' => $town->id, 'latitude' => 30.3215, 'longitude' => -86.1410]);
    $farther = Place::factory()->create(['town_id' => $town->id, 'latitude' => 30.3500, 'longitude' => -86.2000]);
    Place::factory()->stay()->create(['town_id' => $town->id, 'latitude' => 30.3211, 'longitude' => -86.1407]);
    Place::factory()->create(['town_id' => $town->id, 'latitude' => 30.6, 'longitude' => -86.1406]);
    Place::factory()->create(['town_id' => $town->id, 'latitude' => 30.3212, 'longitude' => -86.1406, 'is_visible' => false]);
    $found = app(PlaceRepository::class)->nearby(30.3210, -86.1406, PlaceCategory::Eat, 10.0, 5);
    expect($found->pluck('id')->all())->toBe([$near->id, $farther->id]);
});
