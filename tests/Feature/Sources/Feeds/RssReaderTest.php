<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ImportSource;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
});

it('reads Visit Panama City Beach items as all-day events on their date', function (): void {
    Http::fake(['www.visitpanamacitybeach.com/*' => Http::response(fixtureBody('feeds/visit-pcb.xml'))]);
    $run = app(RunImportAction::class)->execute(ImportSource::EventsVisitPcb);
    expect($run->created)->toBe(5)
        ->and(Event::where('title', 'Duplin Winery Music Bingo')->first())
        ->is_all_day->toBeTrue()->starts_at->toDateTimeString()->toBe('2026-12-21 06:00:00')->ends_at->toDateTimeString()->toBe('2026-12-22 05:59:59')
        ->town->slug->toBe('panama-city-beach')->url->toBe('https://www.visitpanamacitybeach.com/event/duplin-winery-music-bingo/28898/')
        ->image_url->toBeNull()
        ->and(Event::where('title', 'Duplin Winery Karaoke')->value('starts_at')->setTimezone('America/Chicago')->toDateString())->toBe('2026-12-23');
});

it('refuses an RSS feed that answers with JSON and hides nothing', function (): void {
    Event::factory()->count(6)->imported(ImportSource::EventsVisitPcb)->create();
    Http::fake(['www.visitpanamacitybeach.com/*' => Http::response('{}')]);
    expect(app(RunImportAction::class)->execute(ImportSource::EventsVisitPcb))->error->toContain('not a valid RSS answer')
        ->and(Event::whereNotNull('missing_since')->count())->toBe(0);
});
