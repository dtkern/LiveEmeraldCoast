<?php

declare(strict_types=1);

use App\Models\Area;
use App\Models\Page;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
});

it('lists the six areas in order', function (): void {
    $names = Area::orderBy('position')->pluck('name')->all();

    expect($names)->toHaveCount(6);

    $this->get('/areas')
        ->assertOk()
        ->assertSeeInOrder($names)
        ->assertSee('href="'.route('areas.show', 'navarre').'"', false)
        ->assertSee('<title>Emerald Coast areas', false);
});

it('shows an area with the list of its towns', function (): void {
    $this->get('/areas/navarre')
        ->assertOk()
        ->assertSee('Navarre')
        ->assertSee('Towns in the Navarre area')
        ->assertSee('href="'.route('towns.show', 'gulf-breeze').'"', false)
        ->assertSee('<title>Navarre area guide', false)
        ->assertSeeInOrder(['"Home"', '"Areas"', '"Navarre"'], false);
});

it('is a 404 for an unknown area', function (): void {
    $this->get('/areas/atlantis')->assertNotFound();
});

it('shows a published intro page of the area', function (): void {
    $area = Area::where('slug', 'navarre')->firstOrFail();
    Page::factory()->intro($area)->published()->withRichText('<p>Florida\'s most relaxing place.</p>')->create();

    $this->get('/areas/navarre')->assertSeeInOrder(["Florida's most relaxing place.", 'Towns in the Navarre area'], false);
});
