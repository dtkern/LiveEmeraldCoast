<?php

declare(strict_types=1);

use App\Models\Place;
use App\Services\Seo\SeoMetaBuilder;
use App\Services\Seo\Sitemap\PlaceSitemapSource;

it('lists the Eat and Stay pages and listed places only in the sitemap', function (): void {
    $place = Place::factory()->create(['updated_at' => '2027-01-05 10:00:00']);
    Place::factory()->create(['missing_since' => now()]);
    Place::factory()->create(['hidden_by_reports_at' => now()]);
    $elsewhere = Place::factory()->create(['canonical_url' => 'https://elsewhere.example.test/p']);
    $entries = collect(app(PlaceSitemapSource::class)->entries());
    expect($entries->pluck('url')->all())->toBe([
        SeoMetaBuilder::canonicalFor('/eat'),
        SeoMetaBuilder::canonicalFor('/stay'),
        SeoMetaBuilder::canonicalFor('/places/'.$place->slug),
    ])->and($entries->last()->lastModified->toDateTimeString())->toBe('2027-01-05 10:00:00')
        ->and($entries->pluck('url'))->not->toContain(SeoMetaBuilder::canonicalFor('/places/'.$elsewhere->slug));
    $this->get('/sitemap.xml')->assertSee(SeoMetaBuilder::canonicalFor('/places/'.$place->slug), false);
});
