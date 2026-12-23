<?php

declare(strict_types=1);

use App\Data\FeedConfig;
use App\Enums\ImportSource;
use App\Services\Sources\Events\CalendarFeedImporter;
use App\Services\Sources\ImporterRegistry;

dataset('feeds', [
    ImportSource::EventsVisitPcb, ImportSource::EventsSeaside, ImportSource::EventsMexicoBeach,
    ImportSource::EventsMattieKelly, ImportSource::EventsPanamaCity, ImportSource::EventsUwf,
]);

it('wires every calendar feed to its own importer', function (ImportSource $source): void {
    expect(config("lec.sources.{$source->value}"))->toHaveKeys(['label', 'credit', 'schedule', 'stale_after_minutes'])
        ->and($source->staleAfterMinutes())->toBe(2880)
        ->and(FeedConfig::for($source)->url)->toStartWith('https://')
        ->and(app(ImporterRegistry::class)->for($source))->toBeInstanceOf(CalendarFeedImporter::class)
        ->and(app(ImporterRegistry::class)->for($source)->source())->toBe($source);
})->with('feeds');

it('lists every events_ case as a feed', function (): void {
    $feeds = array_values(array_filter(ImportSource::cases(), fn (ImportSource $s): bool => str_starts_with($s->value, 'events_')));
    expect($feeds)->toHaveCount(6)
        ->and(array_keys(config('lec.event_feeds')))->toBe(array_column($feeds, 'value'));
});

it('refuses a source without a feed', function (): void {
    expect(fn () => FeedConfig::for(ImportSource::Ticketmaster))->toThrow(InvalidArgumentException::class);
});

it('reads the coast\'s time zone traps from the feed settings', function (): void {
    expect(FeedConfig::for(ImportSource::EventsPanamaCity))->wallClockZone->toBe('America/Chicago')->format->toBe('ical')->defaultTown->toBe('panama-city')
        ->and(FeedConfig::for(ImportSource::EventsMattieKelly))->wallClockZone->toBeNull()
        ->and(FeedConfig::for(ImportSource::EventsSeaside))->excludeCategories->toBe(['Fitness & Wellness', 'group fitness', 'Tennis'])->requireCategory->toBeTrue()->ignoreCity->toBeTrue()->pageDelayMs->toBe(0)
        ->and(FeedConfig::for(ImportSource::EventsUwf))->includeAudiences->toBe(['General Public'])->includeTypes->toBe(['Athletics', 'Performance', 'Special Event']);
});
