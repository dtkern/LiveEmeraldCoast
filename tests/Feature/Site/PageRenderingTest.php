<?php

declare(strict_types=1);

use App\Actions\Page\PublishPageAction;
use App\Models\Media;
use App\Models\Page;
use App\Services\Content\PagePreviewUrl;
use Database\Seeders\AreaSeeder;
use Database\Seeders\HomePageSeeder;

it('serves published pages and hides drafts unless previewed', function (): void {
    $draft = Page::factory()->custom('our-beaches')->draft()->create();
    $this->get('/our-beaches')->assertNotFound();
    $this->get(PagePreviewUrl::for($draft))->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/preview/pages/'.$draft->id)->assertForbidden();   // unsigned
    app(PublishPageAction::class)->execute($draft);
    $this->get('/our-beaches')->assertOk();
});

it('renders the seeded home page with the towns of the current area', function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    $this->get('/')->assertOk()->assertSee("What's on near you this weekend")->assertSee('Sandestin')
        ->assertSee('data-header="over-hero"', false);
});

it('seeds the home page once', function (): void {
    $this->seed([HomePageSeeder::class, HomePageSeeder::class]);

    expect(Page::count())->toBe(1);
});

it('is a 404 without a published home page', function (): void {
    Page::factory()->home()->draft()->create();

    $this->get('/')->assertNotFound();
});

it('does not serve the home or an intro page at a slug', function (): void {
    Page::factory()->home()->published()->create();

    $this->get('/home')->assertNotFound();
    $this->get('/UPPER')->assertNotFound();
});

it('shows the page title and a solid header when the page has no hero', function (): void {
    Page::factory()->custom('plain')->published()->withRichText('<p>Just text</p>')->create(['title' => 'Plain page']);

    $this->get('/plain')->assertOk()->assertSee('Plain page')->assertSee('Just text')->assertSee('data-header="solid"', false);
});

it('shows the site 404 page', function (): void {
    $this->seed(AreaSeeder::class);

    $this->get('/does-not-exist')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('data-header="solid"', false)
        ->assertSee('href="'.route('areas.index').'"', false)
        ->assertSee('<meta name="robots" content="noindex', false);
});

it('lets the keyboard reach a scrolling picture strip', function (): void {
    $media = Media::factory()->count(2)->create();
    Page::factory()->custom('strip')->published()->create(['sections' => [
        ['type' => 'image_gallery', 'variant' => 'strip', 'data' => ['media_ids' => $media->pluck('id')->all(), 'caption' => 'Sunrise on the Gulf']],
    ]]);

    $this->get('/strip')->assertOk()->assertSee('role="region" aria-label="Sunrise on the Gulf" tabindex="0"', false);
});
