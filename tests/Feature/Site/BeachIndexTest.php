<?php

declare(strict_types=1);

use App\Enums\RipCurrentRisk;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Services\Navigation\SiteNavigation;
use App\Services\Seo\JsonLdValidator;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('lists beaches by area with the main menu item', function (): void {
    $this->get('/beaches')->assertOk()
        ->assertSee('<h1', false)->assertSee('Rip current risk, water temperature and every public access, from Panama City to Pensacola.')
        ->assertSeeInOrder(['data-area="panama-city"', 'Mexico Beach', 'data-area="navarre"', 'Opal Beach', 'data-area="pensacola"', 'Fort Pickens'], false)
        ->assertSee('href="'.route('beaches.show', 'fort-pickens').'"', false);

    expect(collect(app(SiteNavigation::class)->main())->pluck('label'))->toContain('Beaches');
});

it('draws every visible beach once on the map and lists a beach in each of its town\'s areas', function (): void {
    Beach::where('slug', 'shell-island')->update(['is_visible' => false]);

    $html = (string) $this->get('/beaches')->getContent();
    $visible = Beach::where('is_visible', true)->count();

    // Okaloosa Island is in the Destin and the Fort Walton Beach areas.
    expect(substr_count($html, 'data-marker'))->toBe($visible)
        ->and(substr_count($html, '>John Beasley Park</a>'))->toBe(2)
        ->and($html)->not->toContain('Shell Island')
        ->toContain('data-map')
        ->and(app(JsonLdValidator::class)->validateHtml($html))->toBe([]);
});

it('calls the map\'s clusters beaches', function (): void {
    $this->get('/beaches')->assertOk()->assertSee('data-cluster-noun="beaches"', false);
});

it('shows today\'s rip current risk and the distance from the visitor\'s town', function (): void {
    $this->travelTo('2026-12-21 09:00:00');
    Beach::where('slug', 'navarre-beach')->update(['nws_zone' => 'FLZ202']);
    ConditionsReading::factory()->surfZone('FLZ202', '2026-12-21', [RipCurrentRisk::High])->create();

    $this->withCookie('lec_town', 'destin')->get('/beaches')->assertOk()
        ->assertSeeInOrder(['Navarre Beach', 'Rip current: High'])
        ->assertSee('0.8 mi');
});

it('credits the National Weather Service under the rip current chips', function (): void {
    $this->travelTo('2026-12-21 09:00:00');
    Beach::where('slug', 'navarre-beach')->update(['nws_zone' => 'FLZ202']);

    $this->get('/beaches')->assertOk()->assertDontSee('Rip current risk: National Weather Service.');

    ConditionsReading::factory()->surfZone('FLZ202', '2026-12-21', [RipCurrentRisk::High])->create();

    $this->get('/beaches')->assertOk()->assertSee('Rip current risk: National Weather Service.');
});
