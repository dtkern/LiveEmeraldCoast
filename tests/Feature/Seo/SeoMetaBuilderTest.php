<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Data\PageContext;
use App\Models\Media;
use App\Models\Page;
use App\Services\Seo\SeoMetaBuilder;

it('builds defaults from the page when SEO fields are empty', function (): void {
    $page = Page::factory()->custom('navarre-guide')->published()->withRichText('<p>'.str_repeat('Sand and sun. ', 30).'</p>')->create(['title' => 'Navarre guide']);
    $seo = app(SeoMetaBuilder::class)->forPage($page, new PageContext(null, null));

    expect($seo->title)->toBe('Navarre guide | LiveEmeraldCoast')
        ->and(mb_strlen($seo->description))->toBeLessThanOrEqual(161)->and($seo->description)->toEndWith('…')
        ->and($seo->description)->toStartWith('Sand and sun.')
        ->and($seo->canonical)->toBe(config('app.url').'/navarre-guide')
        ->and($seo->robots)->toBeNull()->and($seo->ogTitle)->toBe('Navarre guide')
        ->and($seo->ogDescription)->toBe($seo->description)
        ->and($seo->ogImage)->toBeNull()->and($seo->twitterCard())->toBe('summary')
        ->and($seo->siteName)->toBe('LiveEmeraldCoast')
        ->and($seo->jsonLd[0]['@type'])->toBe('BreadcrumbList');
});

it('lets owner fields win and honors noindex and noindex_all', function (): void {
    $image = Media::factory()->create(['width' => 2000, 'height' => 1000, 'alt' => 'Pier']);
    $page = Page::factory()->custom('pier')->published()->create([
        'title' => 'Pier', 'seo_title' => 'Pensacola Beach Pier', 'seo_description' => 'Fishing and sunsets.',
        'og_title' => 'The pier', 'og_description' => 'Go at sunset.', 'og_image_media_id' => $image->id,
        'canonical_url' => 'https://example.com/pier',
    ]);
    $seo = app(SeoMetaBuilder::class)->forPage($page, new PageContext(null, null));

    expect($seo->title)->toBe('Pensacola Beach Pier | LiveEmeraldCoast')
        ->and($seo->description)->toBe('Fishing and sunsets.')
        ->and($seo->canonical)->toBe('https://example.com/pier')
        ->and($seo->ogTitle)->toBe('The pier')->and($seo->ogDescription)->toBe('Go at sunset.')
        ->and($seo->ogImage->width)->toBe(1600)->and($seo->ogImage->height)->toBe(800)
        ->and($seo->ogImage->url)->toEndWith('-1600.webp')->and($seo->ogImage->alt)->toBe('Pier')
        ->and($seo->twitterCard())->toBe('summary_large_image');

    $page->update(['noindex' => true]);
    expect(app(SeoMetaBuilder::class)->forPage($page, new PageContext(null, null))->robots)->toBe('noindex, nofollow');

    $page->update(['noindex' => false]);
    app(SaveSettingsAction::class)->execute(['seo.noindex_all' => true]);
    expect(app(SeoMetaBuilder::class)->forPage($page, new PageContext(null, null))->robots)->toBe('noindex, nofollow');
});

it('keeps a title that already names the site and titles the home page', function (): void {
    $home = Page::factory()->home()->published()->create();
    $named = Page::factory()->custom('about')->published()->create(['seo_title' => 'About LiveEmeraldCoast']);
    $builder = app(SeoMetaBuilder::class);

    expect($builder->forPage($home, new PageContext(null, null))->title)->toBe('LiveEmeraldCoast · Beaches, events and things to do from Panama City to Pensacola')
        ->and($builder->forPage($home, new PageContext(null, null))->canonical)->toBe(config('app.url').'/')
        ->and($builder->forPage($home, new PageContext(null, null))->jsonLd[0]['@type'])->toBe('WebSite')
        ->and($builder->forPage($named, new PageContext(null, null))->title)->toBe('About LiveEmeraldCoast');
});

it('takes the hero picture, then the default share image', function (): void {
    $hero = Media::factory()->create();
    $default = Media::factory()->create(['variants' => []]);
    $withHero = Page::factory()->custom('hero')->create(['sections' => [['type' => 'hero', 'variant' => 'full_bleed', 'data' => ['headline' => 'Hi', 'image_media_id' => $hero->id]]]]);
    $plain = Page::factory()->custom('plain')->create();
    $builder = app(SeoMetaBuilder::class);

    expect($builder->forPage($withHero, new PageContext(null, null))->ogImage->url)->toBe($hero->url(1600))
        ->and($builder->forPage($plain, new PageContext(null, null))->ogImage)->toBeNull();

    app(SaveSettingsAction::class)->execute(['seo.default_og_media_id' => $default->id]);

    expect($builder->forPage($plain, new PageContext(null, null))->ogImage->url)->toBe($default->url())
        ->and($builder->forPage($plain, new PageContext(null, null))->ogImage->width)->toBe($default->width);
});

it('uses the site description when the page has no text and noindexes previews', function (): void {
    $page = Page::factory()->custom('empty')->create();
    $seo = app(SeoMetaBuilder::class)->forPage($page, new PageContext(null, null, isPreview: true));

    expect($seo->description)->toContain('Emerald Coast')->and($seo->robots)->toBe('noindex, nofollow');
});
