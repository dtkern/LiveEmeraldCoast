<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\Town;
use App\Services\Content\AutomaticSections;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->town = Town::where('slug', 'gulf-breeze')->firstOrFail();
});

function heroSection(string $headline): array
{
    return ['type' => 'hero', 'variant' => 'full_bleed', 'data' => [
        'headline' => $headline, 'subheadline' => null, 'image_media_id' => null, 'cta_label' => null, 'cta_url' => null,
    ]];
}

function richTextSection(string $html): array
{
    return ['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => $html, 'anchor' => null]];
}

it('shows the town with its areas and the towns of its first area', function (): void {
    $this->get('/towns/gulf-breeze')
        ->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('Gulf Breeze')
        ->assertSeeInOrder(['Part of:', 'Navarre', '·', 'Pensacola'])
        ->assertSee('href="'.route('areas.show', 'navarre').'"', false)
        ->assertSee('href="'.route('areas.show', 'pensacola').'"', false)
        ->assertSee('Nearby in the Navarre area')
        ->assertSee('href="'.route('towns.show', 'holley').'"', false);
});

it('is a 404 for a hidden or unknown town', function (): void {
    Town::factory()->hidden()->create(['slug' => 'secret-cove', 'name' => 'Secret Cove']);

    $this->get('/towns/secret-cove')->assertNotFound();
    $this->get('/towns/atlantis')->assertNotFound();
});

it('puts a published intro page hero in place of the automatic one and its text above the automatic sections', function (): void {
    Page::factory()->intro($this->town)->published()->create([
        'title' => 'Gulf Breeze',
        'sections' => [heroSection('Gulf Breeze, between two bays'), richTextSection('<p>Quiet streets and the Naval Live Oaks trail.</p>')],
    ]);

    $this->get('/towns/gulf-breeze')
        ->assertOk()
        ->assertSee('Gulf Breeze, between two bays')
        ->assertDontSee('Part of:')
        ->assertSeeInOrder(['Naval Live Oaks trail', 'Nearby in the Navarre area']);
});

it('keeps the automatic hero when the intro page does not lead with one', function (): void {
    Page::factory()->intro($this->town)->published()->create(['sections' => [richTextSection('<p>Owner words.</p>')]]);

    $this->get('/towns/gulf-breeze')->assertSeeInOrder(['Part of:', 'Owner words.', 'Nearby in the Navarre area']);
});

it('ignores a draft intro page publicly but uses its SEO title', function (): void {
    Page::factory()->intro($this->town)->draft()->create([
        'sections' => [heroSection('Draft hero headline'), richTextSection('<p>Draft words.</p>')],
        'seo_title' => 'Gulf Breeze beaches and bayside parks',
    ]);

    $this->get('/towns/gulf-breeze')
        ->assertOk()
        ->assertDontSee('Draft hero headline')
        ->assertDontSee('Draft words.')
        ->assertSee('Part of:')
        ->assertSee('<title>Gulf Breeze beaches and bayside parks', false);
});

it('falls back to a generated title, description and breadcrumbs', function (): void {
    $this->get('/towns/gulf-breeze')
        ->assertSee('<title>Things to do in Gulf Breeze, Florida', false)
        ->assertSee("Beaches, events, places to eat and things to do in Gulf Breeze, on Florida's Emerald Coast.")
        ->assertSee('<link rel="canonical" href="'.url('/towns/gulf-breeze').'"', false)
        ->assertSee('"BreadcrumbList"', false)
        ->assertSeeInOrder(['"Home"', '"Navarre"', '"Gulf Breeze"'], false);
});

it('shows sections that later plans append', function (): void {
    app(AutomaticSections::class)->appendForTown('rich_text', 'default', ['html' => '<p>Later plan</p>']);

    expect(app(AutomaticSections::class)->forTown($this->town))->toHaveCount(8);   // beach conditions (1B), events this weekend (1C), beaches nearby (1B), things to do and places to eat nearby (1D), photo gallery (1C), towns in the area, this one

    $this->get('/towns/gulf-breeze')->assertSeeInOrder(['Nearby in the Navarre area', 'Later plan']);
});

it('labels a sponsored intro page and marks its links', function (): void {
    Page::factory()->intro($this->town)->published()->create([
        'sponsored_by' => 'Destin Charters',
        'sections' => [['type' => 'cta_band', 'variant' => 'light', 'data' => ['headline' => 'Fish with us', 'text' => null, 'cta_label' => 'Book', 'cta_url' => 'https://charters.example']]],
    ]);

    $this->get('/towns/gulf-breeze')
        ->assertSee('Sponsored by Destin Charters')
        ->assertSee('href="https://charters.example" rel="noopener nofollow sponsored"', false);
});
