<?php

declare(strict_types=1);

use App\Actions\Beach\MergeBeachesAction;
use App\Actions\Page\OpenIntroPageAction;
use App\Actions\Page\PublishPageAction;
use App\Models\Beach;
use App\Models\Page;
use App\Services\Seo\JsonLdValidator;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('shows a beach page with its conditions, map and nearby beaches', function (): void {
    $this->get('/beaches/casino-beach')->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('Pensacola Beach (Casino Beach)')->assertSeeText('In Pensacola Beach')
        ->assertSee('href="'.route('towns.show', 'pensacola-beach').'"', false)
        ->assertSee('Check the posted flag at the beach.')->assertSee('Beach access at Pensacola Beach (Casino Beach)')
        ->assertSee('Beaches nearby')->assertSee('Fort Pickens')
        ->assertSee('Conditions at Pensacola Beach (Casino Beach)');
});

it('renders a beach with nothing linked', function (): void {
    $alys = Beach::where('slug', 'alys-beach')->first();
    $alys->update(['tide_station' => null, 'water_temp_station' => null, 'uv_zip' => null, 'nws_zone' => null]);

    $this->get('/beaches/alys-beach')->assertOk()
        ->assertSee('No public access points are listed for this beach.')->assertSee('Conditions are not available right now.');
});

it('hides hidden beaches and redirects merged ones', function (): void {
    Beach::where('slug', 'shell-island')->update(['is_visible' => false]);

    $this->get('/beaches/shell-island')->assertNotFound();
    $this->get('/beaches/atlantis')->assertNotFound();

    app(MergeBeachesAction::class)->execute(Beach::where('slug', 'seaside')->firstOrFail(), Beach::where('slug', 'watercolor')->firstOrFail());

    $this->get('/beaches/seaside')->assertStatus(301)->assertRedirect('/beaches/watercolor');
});

it('lets a published intro page lead the beach page', function (): void {
    $page = app(OpenIntroPageAction::class)->execute(Beach::where('slug', 'navarre-beach')->firstOrFail());
    $page->update(['sections' => [
        ['type' => 'hero', 'variant' => 'full_bleed', 'data' => ['headline' => 'Navarre Beach, the quiet one', 'subheadline' => null, 'image_media_id' => null, 'cta_label' => null, 'cta_url' => null]],
        ['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p>Owner words about Navarre.</p>', 'anchor' => null]],
    ]]);
    app(PublishPageAction::class)->execute($page->refresh());

    $this->get('/beaches/navarre-beach')->assertOk()
        ->assertSee('Navarre Beach, the quiet one')
        ->assertDontSeeText('In Navarre Beach')
        ->assertSeeInOrder(['Navarre Beach, the quiet one', 'Owner words about Navarre.', 'Conditions at Navarre Beach', 'Beach access at Navarre Beach']);
});

it('keeps the automatic hero under a draft intro page but uses its SEO title', function (): void {
    Page::factory()->intro(Beach::where('slug', 'navarre-beach')->firstOrFail())->draft()->create([
        'seo_title' => 'Navarre Beach, quiet sand',
        'sections' => [['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p>Draft words.</p>', 'anchor' => null]]],
    ]);

    $this->get('/beaches/navarre-beach')->assertOk()
        ->assertSeeText('In Navarre Beach')->assertDontSee('Draft words.')
        ->assertSee('<title>Navarre Beach, quiet sand', false);
});

it('writes Beach JSON-LD and lists beaches in the sitemap', function (): void {
    $html = (string) $this->get('/beaches/navarre-beach')->getContent();

    expect($html)->toContain('"@type":"Beach"')->toContain('"addressLocality":"Navarre Beach"')
        ->toContain('"@type":"BreadcrumbList"')->toContain('<title>Navarre Beach beach conditions and access')
        ->toContain('Rip current risk, water temperature, tides and every public beach access with parking and restrooms at Navarre Beach in Navarre Beach, Florida.')
        ->and(app(JsonLdValidator::class)->validateHtml($html))->toBe([]);

    $this->get('/sitemap.xml')->assertSee(config('app.url').'/beaches/navarre-beach')->assertSee(config('app.url').'/beaches<', false);
});
