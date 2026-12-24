<?php

declare(strict_types=1);

use App\Contracts\ConditionsProvider;
use App\Enums\RipCurrentRisk;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\Town;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:00', 'UTC'));
    $this->seed(AreaSeeder::class);
});

it('shows the town page strip for the town\'s nearest beach', function (): void {
    $destin = Town::where('slug', 'destin')->first();
    Beach::factory()->linked(zone: 'FLZ206')->create(['name' => 'Far Beach', 'town_id' => $destin->id, 'latitude' => 30.30, 'longitude' => -87.40]);
    Beach::factory()->linked(zone: 'FLZ206')->create(['name' => 'Norriego Point', 'town_id' => $destin->id, 'latitude' => 30.39035, 'longitude' => -86.50838]);
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Moderate])->create();

    $this->get('/towns/destin')
        ->assertOk()
        ->assertSee('data-conditions-strip', false)
        ->assertSee('Conditions at Norriego Point')
        ->assertSee('Rip current: Moderate');
});

it('lets keyboard users scroll a strip wider than the screen', function (): void {
    $destin = Town::where('slug', 'destin')->first();
    Beach::factory()->linked(zone: 'FLZ206')->create(['name' => 'Norriego Point', 'town_id' => $destin->id, 'latitude' => 30.39035, 'longitude' => -86.50838]);
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Moderate])->create();

    $html = (string) $this->get('/towns/destin')->getContent();

    expect($html)->toMatch('/<div[^>]*overflow-x-auto[^>]*tabindex="0"[^>]*role="region"[^>]*aria-label="Beach conditions"/');
});

it('shows no strip for a town more than 25 miles from any beach', function (): void {
    Beach::factory()->linked(zone: 'FLZ206')->create(['latitude' => 30.39, 'longitude' => -86.50]);
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Moderate])->create();

    expect(app(ConditionsProvider::class)->forTown(Town::where('slug', 'milton')->first()))->toBeNull()
        ->and(app(ConditionsProvider::class)->forTown(Town::where('slug', 'destin')->first()))->not->toBeNull();
    $this->get('/towns/milton')->assertOk()->assertDontSee('data-conditions-strip', false);
});

it('credits the sources of what the strip shows', function (): void {
    $destin = Town::where('slug', 'destin')->first();
    Beach::factory()->linked(zone: 'FLZ206')->create(['name' => 'Norriego Point', 'town_id' => $destin->id, 'latitude' => 30.39035, 'longitude' => -86.50838]);
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Moderate])->create();

    $html = (string) $this->get('/towns/destin')->assertOk()->getContent();

    expect($html)->toMatch('/<div data-conditions-strip.*?Rip current: Moderate.*?<\/ul>\s*<p[^>]*>Sources: National Weather Service<\/p>/s');
});
