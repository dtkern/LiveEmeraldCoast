<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Models\Beach;
use App\Models\BeachAccessPoint;

it('lists the beach\'s access points as map markers with directions', function (): void {
    $beach = Beach::factory()->create(['name' => 'Navarre Beach']);
    BeachAccessPoint::factory()->fdep('34SR008000')->for($beach)->create(['name' => 'Michigan Street', 'has_parking' => true, 'parking_spaces' => 36, 'has_restrooms' => false, 'latitude' => 30.3749096, 'longitude' => -86.8995738]);
    BeachAccessPoint::factory()->fdep('X1')->for($beach)->missing()->create(['name' => 'Gone']);

    $html = renderLiveSection('beach_access_map', 'map', ['beach_id' => $beach->id]);

    expect($html)->toContain('Beach access at Navarre Beach')->toContain('data-map')->toContain('data-marker')
        ->toContain('36 spaces')->not->toContain('Restrooms')->not->toContain('Gone')
        ->toContain('https://www.google.com/maps/dir/?api=1&amp;destination=30.3749096,-86.8995738')
        ->toContain('aria-label="Directions to Michigan Street"')
        ->toContain('id="beach-access-'.$beach->id.'"')->toContain('data-list="beach-access-'.$beach->id.'"')
        ->toContain('Access data: Florida DEP');
});

it('calls the access map\'s clusters beach accesses', function (): void {
    $beach = Beach::factory()->create();
    BeachAccessPoint::factory()->fdep('34SR008000')->for($beach)->create();

    expect(renderLiveSection('beach_access_map', 'map', ['beach_id' => $beach->id]))->toContain('data-cluster-noun="beach accesses"');
});

it('shows the number and every known amenity, crediting each source once', function (): void {
    $beach = Beach::factory()->create();
    BeachAccessPoint::factory()->walton('w-18')->for($beach)->create([
        'name' => 'Santa Clara Street', 'access_number' => '18', 'address' => '3468 E County Hwy 30A',
        'has_parking' => true, 'parking_fee' => true, 'has_restrooms' => true, 'has_showers' => true, 'has_walkover' => true,
        'is_ada' => true, 'has_lifeguard' => true, 'allows_dogs' => true,
    ]);
    BeachAccessPoint::factory()->walton('w-19')->for($beach)->create(['name' => 'Another']);
    BeachAccessPoint::factory()->owner()->for($beach)->create(['name' => 'Owner steps']);
    BeachAccessPoint::factory()->for($beach)->create(['name' => 'Hidden steps', 'is_visible' => false]);

    $html = renderLiveSection('beach_access_map', 'map', ['beach_id' => $beach->id]);

    expect($html)->toContain('Santa Clara Street')->toContain('#18')->toContain('3468 E County Hwy 30A')
        ->toContain('Paid parking')->toContain('Restrooms')->toContain('Showers')->toContain('Walkover')
        ->toContain('Wheelchair access')->toContain('Lifeguard')->toContain('Dogs allowed')
        ->toContain('Owner steps')->not->toContain('Hidden steps')
        ->and(substr_count($html, 'Walton County TDC'))->toBe(1)
        ->and(substr_count($html, 'data-marker'))->toBe(3);
});

it('centers on the beach when it has no public access points', function (): void {
    $beach = Beach::factory()->create(['name' => 'Alys Beach', 'latitude' => 30.2841, 'longitude' => -86.03]);

    $html = renderLiveSection('beach_access_map', 'map', [], new PageContext(null, null, beach: $beach));

    expect(substr_count($html, 'data-marker'))->toBe(1)
        ->and($html)->toContain('No public access points are listed for this beach.')
        ->toContain('data-lat="30.2841"')->not->toContain('Access data:');
});

it('shows no map without a beach', function (): void {
    expect(renderLiveSection('beach_access_map', 'map', []))->not->toContain('data-map')->not->toContain('Beach access at')
        ->toContain('No beach is chosen for this map.');
});
