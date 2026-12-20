<?php

declare(strict_types=1);

use App\Actions\Page\OpenIntroPageAction;
use App\Actions\Setting\SaveSettingsAction;
use App\Data\SeoImage;
use App\Data\SeoMeta;
use App\Filament\Admin\Resources\Pages\Pages\EditPage;
use App\Filament\Forms\SeoFieldset;
use App\Models\Media;
use App\Models\Page;
use App\Models\Town;
use App\Models\User;
use App\Services\Seo\JsonLdValidator;
use Database\Seeders\AreaSeeder;
use Database\Seeders\HomePageSeeder;
use Illuminate\Support\Facades\Blade;

it('writes Open Graph, X card and valid JSON-LD in the head', function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    app(SaveSettingsAction::class)->execute(['social.x' => 'https://x.com/LiveEmeraldCoast', 'social.instagram' => 'https://www.instagram.com/lec']);
    $html = $this->get('/')->getContent();

    expect($html)->toContain('<meta property="og:title"')->toContain('<meta name="twitter:site" content="@LiveEmeraldCoast"')
        ->toContain('"@type":"WebSite"')->toContain('"sameAs":["https://www.instagram.com/lec","https://x.com/LiveEmeraldCoast"]')
        ->toContain('<link rel="canonical" href="'.config('app.url').'/">')
        ->toContain('<meta property="og:locale" content="en_US">')
        ->toContain('<meta name="description"')
        ->and(substr_count($html, '<title>'))->toBe(1);
    expect(app(JsonLdValidator::class)->validateHtml($html))->toBe([]);
});

it('writes breadcrumbs on a custom page and robots when hidden', function (): void {
    Page::factory()->custom('hidden')->published()->create(['title' => 'Hidden', 'noindex' => true]);
    $html = $this->get('/hidden')->getContent();

    expect($html)->toContain('<meta name="robots" content="noindex, nofollow">')
        ->toContain('"@type":"BreadcrumbList"');
    expect(app(JsonLdValidator::class)->validateHtml($html))->toBe([]);
});

it('writes the share image tags and escapes JSON-LD', function (): void {
    $seo = new SeoMeta('T', 'D', 'https://lec.test/x', null, 'LiveEmeraldCoast', 'OG T', 'OG D',
        new SeoImage('https://lec.test/a.webp', 1600, 900, 'Pier'), 'article', null,
        [['@context' => 'https://schema.org', '@type' => 'Thing', 'name' => '</script><script>alert(1)</script>']]);
    $html = Blade::render('<x-site.head :seo="$seo" />', ['seo' => $seo]);

    expect($html)->toContain('<meta property="og:image" content="https://lec.test/a.webp">')
        ->toContain('<meta property="og:image:width" content="1600">')
        ->toContain('<meta property="og:image:alt" content="Pier">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('<meta name="twitter:image" content="https://lec.test/a.webp">')
        ->toContain('<meta property="og:type" content="article">')
        ->not->toContain('</script><script>alert');
});

it('finds problems in JSON-LD', function (): void {
    $validator = app(JsonLdValidator::class);

    expect($validator->validateHtml('<script type="application/ld+json">{nope</script>'))->toHaveCount(1)
        ->and($validator->validateHtml('<script type="application/ld+json">{"@type":"Thing"}</script>'))->toHaveCount(1)
        ->and($validator->validateHtml('<script type="application/ld+json">{"@context":"https://schema.org","@type":"BreadcrumbList","itemListElement":[{"@type":"ListItem","name":"Home"}]}</script>'))->not->toBe([])
        ->and($validator->validateHtml('<p>No data</p>'))->toBe([]);
});

it('previews the share card with the page title when the share title is empty', function (): void {
    $preview = SeoFieldset::previewData(['title' => 'Navarre Beach', 'seo_title' => null, 'og_title' => null, 'seo_description' => null, 'og_description' => null, 'slug' => 'navarre-beach']);

    expect($preview['title'])->toBe('Navarre Beach')
        ->and($preview['host'])->toBe(parse_url(config('app.url'), PHP_URL_HOST))
        ->and(view('filament.forms.share-preview', ['preview' => $preview])->render())->toContain('Navarre Beach');
});

it('previews the share card with the defaults the site uses', function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());
    $hero = Media::factory()->create();
    $home = Page::factory()->home()->published()->create(['sections' => [
        ['type' => 'hero', 'variant' => 'full_bleed', 'data' => ['headline' => 'Gulf days', 'subheadline' => 'Sugar-white sand and emerald water all year.', 'image_media_id' => $hero->id, 'cta_label' => null, 'cta_url' => null]],
    ]]);
    $intro = app(OpenIntroPageAction::class)->execute(Town::where('slug', 'destin')->firstOrFail());

    Livewire\Livewire::test(EditPage::class, ['record' => $home->getRouteKey()])
        ->assertSee('LiveEmeraldCoast · Beaches, events and things to do')
        ->assertSee('Gulf days Sugar-white sand and emerald water all year.')
        ->assertSee($hero->url(1600), false);

    Livewire\Livewire::test(EditPage::class, ['record' => $intro->getRouteKey()])
        ->assertSee('Things to do in Destin, Florida');
});
