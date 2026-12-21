<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ImportSource;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\Client\Request;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
});

it('reads public UWF events and leaves out the rest', function (): void {
    Http::fake(fn (Request $request) => $request['page'] === '2'
        ? Http::response('{"events":[],"page":{"current":2,"total":2}}')
        : Http::response(fixtureBody('feeds/uwf.json')));
    $run = app(RunImportAction::class)->execute(ImportSource::EventsUwf);
    expect($run->created)->toBe(4)
        ->and(Event::where('title', 'like', '%Nursing%')->exists())->toBeFalse()
        ->and(Event::where('title', "University of West Florida Women's Basketball vs North Alabama - Jersey Night with Jersey Raffle")->first())
        ->starts_at->toDateTimeString()->toBe('2026-12-22 00:00:00')->town->slug->toBe('pensacola')->latitude->toBe('30.5453380')
        ->external_id->toBe('53573900129994')->url->toBe('https://events.uwf.edu/event/university-of-west-florida-womens-basketball-vs-north-alabama');
    Http::assertSent(fn (Request $r): bool => $r['days'] === '180' && $r['pp'] === '100' && $r['page'] === '1');
    Http::assertSentCount(2);
});
