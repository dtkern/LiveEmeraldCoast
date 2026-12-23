<?php

declare(strict_types=1);

use App\Models\Event;
use App\Services\Seo\SeoMetaBuilder;
use App\Services\Seo\Sitemap\EventSitemapSource;
use Carbon\CarbonImmutable;

it('lists the events page and every listed event with its last change', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-06 18:00', 'UTC'));
    $event = Event::factory()->create(['updated_at' => '2027-01-05 10:00:00']);
    Event::factory()->pending()->create();
    $entries = collect(app(EventSitemapSource::class)->entries());
    expect($entries->pluck('url')->all())->toBe([SeoMetaBuilder::canonicalFor('/events'), SeoMetaBuilder::canonicalFor('/events/'.$event->slug)])
        ->and($entries->last()->lastModified->toDateTimeString())->toBe('2027-01-05 10:00:00');
});

it('leaves out an event whose canonical address points elsewhere', function (): void {
    $event = Event::factory()->create(['canonical_url' => 'https://elsewhere.example.test/e']);
    expect(collect(app(EventSitemapSource::class)->entries())->pluck('url')->all())->not->toContain(SeoMetaBuilder::canonicalFor('/events/'.$event->slug));
});
