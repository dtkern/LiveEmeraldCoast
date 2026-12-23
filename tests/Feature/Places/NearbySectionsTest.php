<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Enums\PlaceKind;
use App\Models\Activity;
use App\Models\Beach;
use App\Models\Place;
use App\Models\Town;
use App\Repositories\PageRepository;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Database\Seeders\HomePageSeeder;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

/** A place at an offset (in degrees of latitude, ~69 miles each) north of the point. */
function placeNorthOf(float $lat, float $lng, float $miles, string $name, PlaceKind $kind = PlaceKind::Restaurant, array $attributes = []): Place
{
    $town = Town::where('slug', 'destin')->first();

    return Place::factory()->kind($kind)->create([
        'name' => $name, 'town_id' => $town->id, 'latitude' => $lat + $miles / 69.0, 'longitude' => $lng, ...$attributes,
    ]);
}

it('lists the nearest places to eat around a beach, not one 11 miles away', function (): void {
    $beach = Beach::where('slug', 'norriego-point')->firstOrFail();
    [$lat, $lng] = [(float) $beach->latitude, (float) $beach->longitude];
    placeNorthOf($lat, $lng, 0.5, 'Harbor Grill', PlaceKind::Restaurant, ['cuisine' => ['Seafood']]);
    placeNorthOf($lat, $lng, 1.0, 'Morning Cup', PlaceKind::Cafe);
    placeNorthOf($lat, $lng, 2.0, 'Taco Spot', PlaceKind::FastFood);
    placeNorthOf($lat, $lng, 3.0, 'Fourth Place');
    placeNorthOf($lat, $lng, 11.0, 'Far Away Diner');
    placeNorthOf($lat, $lng, 0.2, 'Hidden Hut', PlaceKind::Restaurant, ['is_visible' => false]);
    placeNorthOf($lat, $lng, 0.3, 'Reported Shack', PlaceKind::Restaurant, ['hidden_by_reports_at' => now()]);
    placeNorthOf($lat, $lng, 0.4, 'Beach Museum', PlaceKind::Museum);

    $html = renderLiveSection('places_to_eat_nearby', 'cards', ['limit' => 3], PageContext::forRequest($beach));

    expect($html)->toContain('Places to eat nearby')
        ->toMatch('/Harbor Grill.*0\.5 mi.*Seafood.*Morning Cup.*Café.*1\.0 mi.*Taco Spot/s')
        ->not->toContain('Fourth Place')->not->toContain('Far Away Diner')->not->toContain('Hidden Hut')
        ->not->toContain('Reported Shack')->not->toContain('Beach Museum')
        ->toContain('See all places to eat')->toContain('href="'.route('places.eat', ['area' => 'destin']).'"')
        ->toContain('© OpenStreetMap contributors');
    expect(renderLiveSection('places_to_eat_nearby', 'list', [], PageContext::forRequest($beach)))
        ->toContain('Fourth Place')->not->toContain('Far Away Diner');
});

it('shows a Viator activity before an attraction on a town page', function (): void {
    $destin = Town::where('slug', 'destin')->firstOrFail();
    placeNorthOf((float) $destin->latitude, (float) $destin->longitude, 0.5, 'Destin History Museum', PlaceKind::Museum);
    placeNorthOf((float) $destin->latitude, (float) $destin->longitude, 0.6, 'Harbor Grill');
    Activity::factory()->create(['title' => 'Sunset Dolphin Cruise', 'town_id' => $destin->id]);

    $this->get('/towns/destin')->assertOk()
        ->assertSeeInOrder(['Things to do nearby', 'Sunset Dolphin Cruise', 'Destin History Museum', 'See all things to do', 'Places to eat nearby', 'Harbor Grill'])
        ->assertSee('We may earn a commission');
});

it('shows attractions without the affiliate note when no activity is listed', function (): void {
    $destin = Town::where('slug', 'destin')->firstOrFail();
    placeNorthOf((float) $destin->latitude, (float) $destin->longitude, 0.5, 'Destin History Museum', PlaceKind::Museum);
    $html = renderLiveSection('things_to_do_nearby', 'cards', [], new PageContext($destin, null));
    expect($html)->toContain('Destin History Museum')->not->toContain('We may earn a commission')
        ->toContain('href="'.route('activities.index', ['area' => 'destin']).'"');
});

it('lists an area\'s activities and attractions on the area page', function (): void {
    $navarre = Town::where('slug', 'navarre')->firstOrFail();
    Activity::factory()->create(['title' => 'Navarre Kayak Tour', 'town_id' => $navarre->id]);
    Activity::factory()->create(['title' => 'Destin Dolphins', 'town_id' => Town::where('slug', 'destin')->value('id')]);
    $this->get('/areas/navarre')->assertOk()->assertSee('Things to do nearby')->assertSee('Navarre Kayak Tour')->assertDontSee('Destin Dolphins');
});

it('says so, without a credit, when nothing is nearby', function (): void {
    $destin = Town::where('slug', 'destin')->firstOrFail();
    expect(renderLiveSection('places_to_eat_nearby', 'cards', [], new PageContext($destin, null)))
        ->toContain('No places to eat are listed near here yet.')->not->toContain('OpenStreetMap')
        ->and(renderLiveSection('places_to_eat_nearby', 'list', [], new PageContext($destin, null)))->toContain('No places to eat are listed near here yet.')
        ->and(renderLiveSection('things_to_do_nearby', 'cards', [], new PageContext($destin, null)))
        ->toContain('Nothing is listed near here yet.')->not->toContain('We may earn a commission');
});

it('puts things to do on the home page', function (): void {
    $this->seed(HomePageSeeder::class);
    expect(collect(app(PageRepository::class)->home()->sections)->pluck('type'))->toContain('things_to_do_nearby');
});
