<?php

declare(strict_types=1);

use App\Actions\Area\SaveAreaAction;
use App\Actions\Beach\SaveBeachAction;
use App\Actions\Page\DeletePageAction;
use App\Actions\Page\PublishPageAction;
use App\Actions\Page\UnpublishPageAction;
use App\Actions\Post\DeletePostAction;
use App\Actions\Post\PublishPostAction;
use App\Actions\Post\SavePostAction;
use App\Actions\PostCategory\SavePostCategoryAction;
use App\Actions\Setting\SaveSettingsAction;
use App\Actions\Town\SaveTownAction;
use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Events\SiteContentChanged;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Town;
use App\Services\Seo\SitemapBuilder;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
});

function sitemapLocs(): array
{
    $response = test()->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = simplexml_load_string((string) $response->getContent());

    expect($xml)->not->toBeFalse();

    $locs = [];
    foreach ($xml->url as $url) {
        $locs[] = (string) $url->loc;
    }

    return $locs;
}

it('lists the public addresses and omits the hidden ones', function (): void {
    Page::factory()->home()->published()->create();
    Page::factory()->custom('our-beaches')->published()->create();
    Page::factory()->custom('draft-page')->draft()->create();
    Page::factory()->custom('secret-page')->published()->create(['noindex' => true]);
    Town::factory()->hidden()->create(['slug' => 'secret-cove']);
    $food = PostCategory::factory()->create(['slug' => 'food']);
    PostCategory::factory()->create(['slug' => 'empty-category']);
    Post::factory()->published()->inCategory($food)->create(['slug' => 'grouper']);
    Post::factory()->published()->create(['slug' => 'soon', 'published_at' => now()->addDay()]);
    Page::factory()->intro(Town::where('slug', 'holley')->firstOrFail())->create(['noindex' => true]);

    $locs = sitemapLocs();

    expect($locs)->toContain(url('/').'/', url('/our-beaches'), url('/towns/destin'), url('/areas/navarre'), url('/areas'),
        url('/blog'), url('/blog/grouper'), url('/blog/category/food'))
        ->not->toContain(url('/draft-page'), url('/secret-page'), url('/towns/secret-cove'), url('/blog/soon'),
            url('/blog/category/empty-category'), url('/towns/holley'))
        ->and($locs)->toHaveCount(count(array_unique($locs)));
});

it('lists the beaches and every visible beach unless its intro page hides it', function (): void {
    $this->seed(BeachSeeder::class);
    Beach::where('slug', 'shell-island')->update(['is_visible' => false]);
    Page::factory()->intro(Beach::where('slug', 'seaside')->firstOrFail())->create(['noindex' => true]);

    expect(sitemapLocs())->toContain(url('/beaches'), url('/beaches/navarre-beach'), url('/beaches/fort-pickens'))
        ->not->toContain(url('/beaches/shell-island'), url('/beaches/seaside'));
});

it('dates a beach by its latest change or its published intro page', function (): void {
    $this->seed(BeachSeeder::class);
    $this->travelTo('2026-12-01 10:00:00');
    Beach::query()->update(['updated_at' => now()]);
    $this->travelTo('2026-12-05 10:00:00');
    Page::factory()->intro(Beach::where('slug', 'navarre-beach')->firstOrFail())->published()->create();
    Page::factory()->intro(Beach::where('slug', 'opal-beach')->firstOrFail())->draft()->create();
    $this->travelBack();

    $this->get('/sitemap.xml')
        ->assertSee('<loc>'.url('/beaches/navarre-beach').'</loc><lastmod>2026-12-05T10:00:00', false)
        ->assertSee('<loc>'.url('/beaches/opal-beach').'</loc><lastmod>2026-12-01T10:00:00', false);
});

it('gives a last modified date', function (): void {
    $this->travelTo('2026-12-01 10:00:00');
    Page::factory()->custom('our-beaches')->published()->create();
    $this->travelBack();

    $this->get('/sitemap.xml')->assertSee('<loc>'.url('/our-beaches').'</loc><lastmod>2026-12-01T10:00:00', false);
});

it('is cached and refreshed when content changes', function (): void {
    $page = Page::factory()->custom('new-guide')->draft()->create();

    expect(sitemapLocs())->not->toContain(url('/new-guide'));

    Page::query()->whereKey($page->id)->update(['status' => 'published']);
    expect(sitemapLocs())->not->toContain(url('/new-guide'));   // still the cached copy

    app(PublishPageAction::class)->execute($page->refresh());
    expect(sitemapLocs())->toContain(url('/new-guide'));
});

it('is empty when the whole site is hidden from search', function (): void {
    Page::factory()->home()->published()->create();
    app(SaveSettingsAction::class)->execute(['seo.noindex_all' => true]);

    expect(sitemapLocs())->toBe([]);
});

it('asks every tagged source', function (): void {
    $source = new class implements SitemapSource
    {
        public function entries(): iterable
        {
            yield new SitemapEntry(url('/beaches/henderson'), null);
        }
    };
    app()->instance('test.source', $source);
    app()->tag(['test.source'], SitemapBuilder::SOURCES_TAG);

    expect(sitemapLocs())->toContain(url('/beaches/henderson'));
});

it('skips a record whose canonical address is elsewhere', function (): void {
    Page::factory()->custom('copy')->published()->create(['canonical_url' => 'https://example.com/original']);

    expect(sitemapLocs())->not->toContain(url('/copy'));
});

it('announces every public change', function (Closure $change): void {
    Event::fake([SiteContentChanged::class]);

    $change();

    Event::assertDispatched(SiteContentChanged::class);
})->with([
    'post published' => [fn () => app(PublishPostAction::class)->execute(Post::factory()->create())],
    'post saved' => [fn () => app(SavePostAction::class)->execute(Post::factory()->create(), ['title' => 'New'])],
    'post deleted' => [fn () => app(DeletePostAction::class)->execute(Post::factory()->create())],
    'category saved' => [fn () => app(SavePostCategoryAction::class)->execute(null, ['name' => 'Food', 'slug' => 'food'])],
    'town saved' => [fn () => app(SaveTownAction::class)->execute(Town::where('slug', 'destin')->firstOrFail(), ['name' => 'Destin'])],
    'beach saved' => [fn () => app(SaveBeachAction::class)->execute(Beach::factory()->create(), ['name' => 'Quiet Beach'])],
    'area saved' => [fn () => app(SaveAreaAction::class)->execute(Area::where('slug', 'navarre')->firstOrFail(), ['name' => 'Navarre'])],
    'page unpublished' => [fn () => app(UnpublishPageAction::class)->execute(Page::factory()->published()->create())],
    'page deleted' => [fn () => app(DeletePageAction::class)->execute(Page::factory()->create())],
    'settings saved' => [fn () => app(SaveSettingsAction::class)->execute(['seo.title_suffix' => ' | LEC'])],
]);

it('leaves a noindex town\'s weekend page out of the sitemap', function (): void {
    Page::factory()->intro(Town::where('slug', 'holley')->firstOrFail())->create(['noindex' => true]);

    expect(sitemapLocs())->toContain(url('/towns/destin/this-weekend'))->not->toContain(url('/towns/holley/this-weekend'));
});

it('lists the newsletter page', function (): void {
    expect(sitemapLocs())->toContain(url('/newsletter'));
});

it('leaves events of a hidden town out of the sitemap', function (): void {
    $town = Town::factory()->create(['slug' => 'secret-cove']);
    App\Models\Event::factory()->for($town)->create(['slug' => 'cove-party', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2)]);
    expect(sitemapLocs())->toContain(url('/events/cove-party'));

    $town->update(['is_visible' => false]);
    Cache::flush();

    expect(sitemapLocs())->not->toContain(url('/events/cove-party'));
});
