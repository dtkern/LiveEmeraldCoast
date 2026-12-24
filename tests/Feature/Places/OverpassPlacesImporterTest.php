<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Enums\PlaceCategory;
use App\Enums\PlaceKind;
use App\Exceptions\SourceException;
use App\Models\Place;
use App\Services\Places\OsmTags;
use App\Services\Sources\Osm\OverpassPlacesImporter;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Sleep;

beforeEach(fn () => $this->seed(AreaSeeder::class));

it('reads the trimmed live answer into places with kinds and towns', function (): void {
    Http::fake(['overpass-api.de/*' => Http::response(fixtureBody('osm/places.json'))]);
    $result = app(OverpassPlacesImporter::class)->import();
    expect(Place::where('name', "Flounder's Chowder House")->first())
        ->kind->toBe(PlaceKind::Restaurant)->category->toBe(PlaceCategory::Eat)
        ->town->slug->toBe('pensacola-beach')->cuisine->toBe(['Seafood'])
        ->slug->toBe('flounders-chowder-house-pensacola-beach')
        ->website->toBe('https://flounderschowderhouse.com/')->phone->toBe('+1-850-932-2003')
        ->and(Place::where('name', 'Holiday Inn Resort Panama City Beach')->first())->kind->toBe(PlaceKind::Hotel)->category->toBe(PlaceCategory::Stay)
        ->and(Place::where('name', 'Amavida Coffee')->first())->kind->toBe(PlaceKind::Cafe)->cuisine->toBe(['Coffee Shop'])->town->slug->toBe('seaside')
        ->and(Place::where('name', "McDonald's")->first()->town->slug)->toBe('shalimar')
        ->and(Place::where('name', 'Air Force Armament Museum')->first())->wikidata->toBe('Q4697880')->category->toBe(PlaceCategory::Do)
        ->and(Place::where('name', 'Hidden Lagoon Super Golf')->first()->kind)->toBe(PlaceKind::MiniGolf)
        ->and(Place::where('name', 'Panama City Marina')->first()->kind)->toBe(PlaceKind::Marina)
        ->and(Place::where('name', 'like', 'Crystal Lake Apartments%')->exists())->toBeFalse()
        ->and(Place::where('name', 'Budget Inn Motel')->exists())->toBeFalse()
        ->and(Place::whereNull('name')->orWhere('name', '')->exists())->toBeFalse()
        ->and($result->created)->toBe(11)
        ->and($result->warnings)->toContain('Skipped node/938494626 Sand Pond Recreation Area: not near a coast town.')
        ->and($result->warnings)->toContain('Skipped node/671081599 DeFuniak Springs (freight): not near a coast town.')
        ->and($result->warnings)->toContain('Skipped node/9906492721 Budget Inn Motel: not near a coast town.');

    $waffle = Place::where('name', 'Waffle House')->first();
    expect($waffle->town->slug)->toBe('panama-city-beach')
        ->and((float) $waffle->latitude)->toBe(30.1835973)
        ->and($waffle->phone)->toBe('+1 850-230-6750')
        ->and($waffle->osm_type)->toBe('way')->and($waffle->osm_id)->toBe(133584316);
    Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
        && str_contains((string) $r['data'], 'out center tags;')
        && str_contains((string) $r['data'], '(29.9,-87.5186,31.0,-85.35)'));
});

it('reads tourism before leisure before amenity', function (array $tags, ?PlaceKind $kind): void {
    expect(OsmTags::kindOf($tags))->toBe($kind);
})->with([
    'a motel that is also an inn' => [['amenity' => 'inn', 'tourism' => 'motel'], PlaceKind::Motel],
    'a marina with a restaurant' => [['leisure' => 'marina', 'amenity' => 'restaurant'], PlaceKind::Marina],
    'a pub' => [['amenity' => 'pub'], PlaceKind::Bar],
    'a hostel' => [['tourism' => 'hostel'], PlaceKind::GuestHouse],
    'a caravan site' => [['tourism' => 'caravan_site'], PlaceKind::RvPark],
    'an arcade' => [['leisure' => 'amusement_arcade'], PlaceKind::Arcade],
    'an apartment' => [['tourism' => 'apartment'], null],
    'an apartment with a cafe' => [['tourism' => 'apartment', 'amenity' => 'cafe'], null],
    'a closed restaurant' => [['amenity' => 'restaurant', 'opening_hours' => 'closed'], null],
    'a disused restaurant' => [['amenity' => 'restaurant', 'disused:amenity' => 'restaurant'], null],
    'a former bar' => [['amenity' => 'bar', 'was:name' => 'Old Bar'], null],
    'a bank' => [['amenity' => 'bank'], null],
]);

it('fails a busy answer after retries and hides nothing', function (): void {
    $place = Place::factory()->create();
    Http::fake(['overpass-api.de/*' => Http::response(fixtureBody('osm/busy.html'), 504)]);
    expect(fn () => app(OverpassPlacesImporter::class)->import())
        ->toThrow(SourceException::class, 'Overpass is busy (HTTP 504).');
    Http::assertSentCount(3);
    Sleep::assertSequence([Sleep::for(5000)->milliseconds(), Sleep::for(15000)->milliseconds()]);
    expect($place->fresh()->missing_since)->toBeNull();
});

it('refuses an answer that is not JSON with elements', function (): void {
    Http::fake(['overpass-api.de/*' => Http::response('<html>remark: runtime error</html>')]);
    expect(fn () => app(OverpassPlacesImporter::class)->import())->toThrow(SourceException::class, 'not a valid Overpass answer');
});

it('runs as the osm_places source', function (): void {
    Http::fake(['overpass-api.de/*' => Http::response(fixtureBody('osm/places.json'))]);
    expect(app(RunImportAction::class)->execute(ImportSource::OsmPlaces))
        ->status->toBe(ImportRunStatus::Succeeded)->created->toBe(11)
        ->and(ImportSource::OsmPlaces->label())->toBe('Places (OpenStreetMap)')
        ->and(ImportSource::OsmPlaces->credit())->toBe('© OpenStreetMap contributors')
        ->and(ImportSource::OsmPlaces->schedule())->toBe('20 4 * * *')
        ->and(ImportSource::OsmPlaces->staleAfterMinutes())->toBe(2880);
});

it('fails a run whose answer stopped early with a runtime error', function (): void {
    $answer = json_decode(fixtureBody('osm/places.json'), true);
    $answer['remark'] = 'runtime error: Query timed out in "query" at line 3 after 181 seconds.';
    Http::fake(['overpass-api.de/*' => Http::response($answer)]);

    expect(fn () => app(OverpassPlacesImporter::class)->import())->toThrow(SourceException::class, 'Overpass stopped early')
        ->and(Place::count())->toBe(0);
});

it('accepts an answer with a remark that is not an error', function (): void {
    $answer = json_decode(fixtureBody('osm/places.json'), true);
    $answer['remark'] = 'The data included in this document is from www.openstreetmap.org.';
    Http::fake(['overpass-api.de/*' => Http::response($answer)]);

    expect(app(OverpassPlacesImporter::class)->import()->created)->toBe(11);
});
