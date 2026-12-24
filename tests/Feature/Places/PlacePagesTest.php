<?php

declare(strict_types=1);

use App\Enums\PlaceKind;
use App\Models\Place;
use App\Models\Town;
use App\Services\Seo\SeoMetaBuilder;
use Database\Seeders\AreaSeeder;

beforeEach(fn () => $this->seed(AreaSeeder::class));

function placeIn(string $townSlug, string $name, PlaceKind $kind = PlaceKind::Restaurant, array $attributes = []): Place
{
    $town = Town::where('slug', $townSlug)->first();

    return Place::factory()->kind($kind)->create([
        'name' => $name, 'town_id' => $town->id, 'latitude' => $town->latitude, 'longitude' => $town->longitude, ...$attributes,
    ]);
}

it('lists the places to eat of the chosen area with kind chips and the OSM credit', function (): void {
    placeIn('destin', 'Harbor Grill');
    placeIn('destin', 'Morning Cup', PlaceKind::Cafe);
    placeIn('destin', 'Harbor Hotel', PlaceKind::Hotel);
    placeIn('pensacola', 'Pensacola Diner');
    $this->get('/eat?area=destin')->assertOk()
        ->assertSee('Places to eat')->assertSee('On the Emerald Coast, from Panama City to Pensacola.')
        ->assertSee('Harbor Grill')->assertSee('Morning Cup')->assertDontSee('Harbor Hotel')->assertDontSee('Pensacola Diner')
        ->assertSee('Cafés')->assertSee('Restaurants')
        ->assertSee('© OpenStreetMap contributors')->assertSee('href="https://www.openstreetmap.org/copyright"', false);
    $this->get('/eat?area=destin&kind=cafe')->assertSee('Morning Cup')->assertDontSee('Harbor Grill');
    $this->get('/stay?area=destin')->assertOk()->assertSee('Places to stay')->assertSee('Harbor Hotel')->assertDontSee('Harbor Grill');
});

it('orders the places by distance from the visitor\'s town, or by name', function (): void {
    placeIn('pensacola', 'Zed Pensacola Grill');
    placeIn('destin', 'Destin Grill');
    placeIn('perdido-key', 'Alpha Perdido Grill');
    $this->withCookie('lec_town', 'pensacola')->get('/eat?area=all')
        ->assertSeeInOrder(['Zed Pensacola Grill', 'Alpha Perdido Grill', 'Destin Grill'])->assertSee('0.0 mi');
    $this->get('/eat?area=all')->assertOk();
});

it('defaults to the visitor\'s area and pages by 24 with a paged canonical', function (): void {
    foreach (range(1, 25) as $i) {
        placeIn('destin', sprintf('Grill %02d', $i));
    }
    placeIn('pensacola', 'Pensacola Diner');
    $this->withCookie('lec_town', 'destin')->get('/eat')->assertSee('Grill 01')->assertDontSee('Pensacola Diner')->assertDontSee('Grill 25');
    $html = $this->get('/eat?area=destin&page=2')->assertSee('Grill 25')->getContent();
    expect($html)->toContain('<link rel="canonical" href="'.SeoMetaBuilder::canonicalFor('/eat').'?area=destin&amp;page=2">');
});

it('shows a place with its facts, map, structured data and breadcrumbs', function (): void {
    $place = placeIn('destin', 'Dewey Destin\'s', PlaceKind::Restaurant, [
        'phone' => '+1 850 555 0100', 'website' => 'https://example.test', 'opening_hours' => 'Mo-Su 11:00-21:00',
        'cuisine' => ['Seafood'], 'address' => '202 Harbor Blvd',
    ]);
    $html = $this->get("/places/{$place->slug}")->assertOk()
        ->assertSee('Restaurant in')->assertSee('href="'.route('towns.show', 'destin').'"', false)
        ->assertSee('href="tel:+18505550100"', false)->assertSee('rel="nofollow noopener"', false)->assertSee('Hours: Mo-Su 11:00-21:00')
        ->assertSee('Hours can change; check with the business.')
        ->assertSee('Seafood')->assertSee('202 Harbor Blvd')->assertSee('google.com/maps/dir/?api=1', false)
        ->assertSee('data-map', false)->assertSee('Report a problem')->assertSee('© OpenStreetMap contributors')
        ->assertSee('<title>Dewey Destin&#039;s, Destin', false)
        ->assertSee('Restaurant in Destin, Florida: Seafood. Address, hours, phone and map.')
        ->getContent();
    $blocks = jsonLdBlocks($html);
    expect($blocks->pluck('@type'))->toContain('Restaurant')->toContain('BreadcrumbList')
        ->and($blocks->firstWhere('@type', 'Restaurant'))
        ->servesCuisine->toBe(['Seafood'])->telephone->toBe('+1 850 555 0100')->url->toBe('https://example.test')
        ->address->toMatchArray(['streetAddress' => '202 Harbor Blvd', 'addressLocality' => 'Destin', 'addressRegion' => 'FL'])
        ->and($blocks->firstWhere('@type', 'BreadcrumbList')['itemListElement'][1]['name'])->toBe('Eat');
});

it('types the structured data by kind', function (PlaceKind $kind, string $type, string $crumb): void {
    $place = placeIn('destin', 'Somewhere', $kind);
    $blocks = jsonLdBlocks($this->get("/places/{$place->slug}")->getContent());
    expect($blocks->pluck('@type'))->toContain($type)
        ->and($blocks->firstWhere('@type', 'BreadcrumbList')['itemListElement'][1]['name'])->toBe($crumb);
})->with([
    [PlaceKind::Cafe, 'CafeOrCoffeeShop', 'Eat'],
    [PlaceKind::Bar, 'BarOrPub', 'Eat'],
    [PlaceKind::Hotel, 'Hotel', 'Stay'],
    [PlaceKind::GuestHouse, 'LodgingBusiness', 'Stay'],
    [PlaceKind::RvPark, 'Campground', 'Stay'],
    [PlaceKind::Museum, 'Museum', 'Things to do'],
    [PlaceKind::Viewpoint, 'TouristAttraction', 'Things to do'],
]);

it('answers 404 for a place that is missing, hidden, reported or in a hidden town', function (array|string $state): void {
    $place = placeIn('destin', 'Gone Grill');

    if ($state === 'hidden town') {
        $place->town->update(['is_visible' => false]);
    } else {
        $place->update($state);
    }

    $this->get("/places/{$place->slug}")->assertNotFound();
    $this->get('/eat?area=all')->assertDontSee('Gone Grill');
})->with([
    'missing' => [['missing_since' => now()]],
    'hidden' => [['is_visible' => false]],
    'reported' => [['hidden_by_reports_at' => now()]],
    'hidden town' => ['hidden town'],
]);

it('turns on Eat and Stay in the menu', function (): void {
    $this->get('/')->assertSee('href="'.route('places.eat').'"', false)->assertSee('href="'.route('places.stay').'"', false);
});

it('names the hidden list heading after the page', function (): void {
    placeIn('destin', 'Harbor Grill');
    placeIn('destin', 'Harbor Hotel', PlaceKind::Hotel);

    $this->get('/eat?area=destin')->assertOk()->assertSee('<h2 class="sr-only">Places to eat</h2>', false);
    $this->get('/stay?area=destin')->assertOk()->assertSee('<h2 class="sr-only">Places to stay</h2>', false);
});
