<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Enums\RipCurrentRisk;
use App\Models\Area;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\Town;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('orders nearby beaches by distance from the page\'s town', function (): void {
    $destin = Town::where('slug', 'destin')->firstOrFail();

    $html = renderLiveSection('beaches_nearby', 'cards', ['limit' => 3], new PageContext($destin, null));

    expect($html)->toContain('Beaches nearby')
        ->and(substr_count($html, 'data-nearby-beach'))->toBe(3);
    expect($html)->toMatch('/Norriego Point.*0\.8 mi.*Henderson Beach State Park.*3\.1 mi.*Crystal Beach.*4\.4 mi/s')
        ->toContain('href="'.route('beaches.show', 'norriego-point').'"');
});

it('measures from the page\'s beach and leaves it out', function (): void {
    $norriego = Beach::where('slug', 'norriego-point')->firstOrFail();

    $html = renderLiveSection('beaches_nearby', 'list', ['limit' => 3], PageContext::forRequest($norriego));

    expect(substr_count($html, 'data-nearby-beach'))->toBe(3)
        ->and($html)->not->toContain('>Norriego Point<')
        ->toMatch('/Henderson Beach State Park.*3\.8 mi.*John Beasley Park.*4\.5 mi.*Crystal Beach.*5\.1 mi/s');
});

it('lists an area\'s beaches by name when only the area is known', function (): void {
    $navarre = Area::where('slug', 'navarre')->firstOrFail();

    $html = renderLiveSection('beaches_nearby', 'list', [], new PageContext(null, $navarre));

    expect($html)->toMatch('/Navarre Beach.*Opal Beach/s')->not->toContain(' mi<')
        ->and(substr_count($html, 'data-nearby-beach'))->toBe(2);
});

it('keeps the limit between 3 and 12, 6 by default, and shows today\'s rip current risk', function (): void {
    $this->travelTo('2026-12-21 09:00:00');
    $destin = Town::where('slug', 'destin')->firstOrFail();
    Beach::where('slug', 'norriego-point')->update(['nws_zone' => 'FLZ206']);
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Moderate])->create();
    $context = new PageContext($destin, null);

    expect(substr_count(renderLiveSection('beaches_nearby', 'cards', [], $context), 'data-nearby-beach'))->toBe(6)
        ->and(substr_count(renderLiveSection('beaches_nearby', 'cards', ['limit' => 1], $context), 'data-nearby-beach'))->toBe(3)
        ->and(substr_count(renderLiveSection('beaches_nearby', 'cards', ['limit' => 40], $context), 'data-nearby-beach'))->toBe(12)
        ->and(renderLiveSection('beaches_nearby', 'cards', [], $context))->toMatch('/Norriego Point.*Rip current: Moderate/s');
});

it('says so when there is nothing to measure from', function (): void {
    expect(renderLiveSection('beaches_nearby', 'cards', [], new PageContext(null, null)))
        ->toContain('Beaches nearby')->not->toContain('data-nearby-beach');
});

it('credits the National Weather Service under the rip current chips', function (): void {
    $this->travelTo('2026-12-21 09:00:00');
    $destin = Town::where('slug', 'destin')->firstOrFail();
    Beach::where('slug', 'norriego-point')->update(['nws_zone' => 'FLZ206']);
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Moderate])->create();
    $context = new PageContext($destin, null);

    expect(renderLiveSection('beaches_nearby', 'cards', [], $context))->toContain('Rip current risk: National Weather Service.')
        ->and(renderLiveSection('beaches_nearby', 'list', [], $context))->toContain('Rip current risk: National Weather Service.');
});
