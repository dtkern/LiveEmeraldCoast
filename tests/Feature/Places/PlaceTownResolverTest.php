<?php

declare(strict_types=1);

use App\Data\PlaceData;
use App\Enums\PlaceKind;
use App\Services\Places\PlaceTownResolver;
use Database\Seeders\AreaSeeder;

beforeEach(fn () => $this->seed(AreaSeeder::class));

it('places a place in a coast town', function (?string $city, float $lat, float $lng, ?string $town): void {
    $place = new PlaceData(
        osmType: 'node', osmId: 1, kind: PlaceKind::Restaurant, name: 'Somewhere', cuisine: null, brand: null,
        address: null, city: $city, phone: null, website: null, openingHours: null, wikidata: null,
        latitude: $lat, longitude: $lng,
    );
    expect(app(PlaceTownResolver::class)->resolve($place)?->slug)->toBe($town);
})->with([
    'a city match beats the nearest town' => ['panama city', 30.1700, -85.7800, 'panama-city'],
    'a city that is no town: the nearest wins' => ['Wright', 30.4562, -86.6375, 'shalimar'],
    'a postal city loses to a town center under a mile away' => ['Santa Rosa Beach', 30.3204, -86.1383, 'seaside'],
    'no city' => [null, 30.1836, -85.8169, 'panama-city-beach'],
    'a named town too far away does not count' => ['Pensacola', 30.1836, -85.8169, 'panama-city-beach'],
    '13 miles from every town' => [null, 30.95, -86.30, null],
]);
