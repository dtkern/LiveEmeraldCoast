<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Town;
use App\Services\Seo\SitemapBuilder;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-23 18:00', 'UTC'));   // Wednesday
});

it('lists this weekend in a town and its nearby towns, each event once', function (): void {
    $destin = Town::where('slug', 'destin')->first();
    $niceville = Town::where('slug', 'niceville')->first();
    Event::factory()->create(['title' => 'Boat Parade', 'town_id' => $destin->id, 'starts_at' => '2026-12-26 23:00:00', 'ends_at' => '2026-12-27 01:00:00']);
    Event::factory()->create(['title' => 'Winter Fest', 'town_id' => $niceville->id, 'is_all_day' => true, 'starts_at' => '2026-12-25 06:00:00', 'ends_at' => '2026-12-28 05:59:59']);
    Event::factory()->create(['title' => 'Next week', 'town_id' => $destin->id, 'starts_at' => '2026-12-30 23:00:00', 'ends_at' => '2026-12-31 01:00:00']);
    Event::factory()->create(['title' => 'Pensacola show', 'town_id' => Town::where('slug', 'pensacola')->value('id'), 'starts_at' => '2026-12-26 23:00:00', 'ends_at' => '2026-12-27 01:00:00']);
    $this->get('/towns/destin/this-weekend')->assertOk()
        ->assertSee('This weekend in Destin')->assertSee('Friday, December 25 – Sunday, December 27 · Events in Destin and nearby towns')
        ->assertSeeInOrder(['Friday', 'Winter Fest', 'Niceville', 'Through Sunday', 'Saturday', 'Boat Parade', 'Destin'])
        ->assertDontSee('Next week')->assertDontSee('Pensacola show')
        ->assertSee('<title>This weekend in Destin: events Dec 25–27', false)
        ->assertSee('<link rel="canonical" href="http://localhost/towns/destin/this-weekend">', false)
        ->assertSee('href="'.route('events.index', ['area' => Town::where('slug', 'destin')->first()->areas->first()->slug]).'"', false)
        ->assertSee('All upcoming events');
});

it('puts an event that started before the weekend under Friday', function (): void {
    Event::factory()->create(['title' => 'Art Week', 'town_id' => Town::where('slug', 'destin')->value('id'), 'is_all_day' => true, 'starts_at' => '2026-12-21 06:00:00', 'ends_at' => '2026-12-26 05:59:59']);
    $this->get('/towns/destin/this-weekend')->assertSeeInOrder(['Friday', 'Art Week', 'Through Friday']);
});

it('says so when nothing is listed and answers 404 for a hidden town', function (): void {
    $this->get('/towns/destin/this-weekend')->assertOk()->assertSee('Nothing is listed for this weekend yet.');
    Town::where('slug', 'destin')->update(['is_visible' => false]);
    $this->get('/towns/destin/this-weekend')->assertNotFound();
    $this->get('/towns/nowhere/this-weekend')->assertNotFound();
});

it('puts each town\'s weekend page in the sitemap with breadcrumbs', function (): void {
    $html = $this->get('/towns/destin/this-weekend')->getContent();
    expect(jsonLdBlocks($html)->firstWhere('@type', 'BreadcrumbList')['itemListElement'])->toHaveCount(3)
        ->and(collect(jsonLdBlocks($html)->firstWhere('@type', 'BreadcrumbList')['itemListElement'])->pluck('name')->all())->toBe(['Home', 'Destin', 'This weekend'])
        ->and(app(SitemapBuilder::class)->xml())->toContain('/towns/destin/this-weekend</loc>');
});
