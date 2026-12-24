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

it('reads Seaside wall-clock times labeled UTC and leaves out the fitness classes', function (): void {
    Http::fake(fn (Request $request) => str_contains($request->url(), 'page=2')
        ? Http::response('{"events":[]}')
        : Http::response(fixtureBody('feeds/seaside.json')));
    $run = app(RunImportAction::class)->execute(ImportSource::EventsSeaside);
    $eve = Event::sole();
    expect($run->created)->toBe(1)
        ->and($eve)->title->toBe('SEASIDE® New Year’s Eve Celebration')->starts_at->toDateTimeString()->toBe('2026-12-31 22:00:00')
        ->town->slug->toBe('seaside')->venue_name->toBe('Seaside Amphitheater')
        ->and($eve->image_url)->toStartWith('https://cdn.seasidefl.com/');
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'page=2'));
    Http::assertSent(fn (Request $r): bool => $r['start_date'] === '2026-12-21 00:00:00' && $r['per_page'] === '50' && $r['status'] === 'publish');
});

it('reads Mexico Beach wall-clock times despite their fixed UTC-5 label', function (): void {
    Http::fake(fn (Request $request) => str_contains($request->url(), 'page=2')
        ? Http::response('{"events":[]}')
        : Http::response(fixtureBody('feeds/mexico-beach.json')));
    app(RunImportAction::class)->execute(ImportSource::EventsMexicoBeach);
    $markets = Event::where('title', 'Farmers & Craft Market')->orderBy('starts_at')->get();
    expect($markets->pluck('slug')->all())->toBe(['farmers-craft-market-2026-12-26', 'farmers-craft-market-2027-01-09', 'farmers-craft-market-2027-01-23'])
        ->and($markets->first())->starts_at->toDateTimeString()->toBe('2026-12-26 15:00:00')
        ->town->slug->toBe('mexico-beach')->venue_name->toBe('Parker Park');
});

it('stops following pages at the page limit', function (): void {
    config(['lec.event_feeds.events_mexico_beach.page_limit' => 2]);
    Http::fake(['mexicobeach.com/*' => Http::response(fixtureBody('feeds/mexico-beach.json'))]);
    app(RunImportAction::class)->execute(ImportSource::EventsMexicoBeach);
    Http::assertSentCount(2);
});

it('refuses a JSON feed that answers with HTML and hides nothing', function (): void {
    Event::factory()->count(6)->imported(ImportSource::EventsMexicoBeach)->create();
    Http::fake(['mexicobeach.com/*' => Http::response('<html>oops</html>')]);
    expect(app(RunImportAction::class)->execute(ImportSource::EventsMexicoBeach))->error->toContain('not a valid JSON answer')
        ->and(Event::whereNotNull('missing_since')->count())->toBe(0);
});

it('leaves out Seaside\'s uncategorized classes and tennis, and places by venue over the postal city', function (): void {
    /** @var array<string, mixed> $body */
    $body = json_decode(fixtureBody('feeds/seaside.json'), true);
    $eve = $body['events'][0];
    $body['events'] = [
        [...$eve, 'id' => 1, 'title' => 'Strength and Conditioning', 'categories' => []],
        [...$eve, 'id' => 2, 'title' => 'Tennis: Eye-Opener Clinics', 'categories' => [['name' => 'Tennis']]],
        [...$eve, 'id' => 3, 'title' => 'Lawn Concert', 'venue' => [...$eve['venue'], 'venue' => 'Lyceum Lawn', 'city' => 'Santa Rosa Beach']],
    ];
    Http::fake(fn (Request $request) => str_contains($request->url(), 'page=2')
        ? Http::response('{"events":[]}')
        : Http::response(json_encode($body)));
    app(RunImportAction::class)->execute(ImportSource::EventsSeaside);
    expect(Event::pluck('title')->all())->toBe(['Lawn Concert'])
        ->and(Event::sole()->town->slug)->toBe('seaside');
});

it('does not follow a next page on another host', function (): void {
    $page = json_decode(fixtureBody('feeds/mexico-beach.json'), true);
    $page['next_rest_url'] = 'https://elsewhere.test/wp-json/tribe/events/v1/events/?page=2';
    Http::fake(['*' => Http::response($page)]);

    app(RunImportAction::class)->execute(ImportSource::EventsMexicoBeach);

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'elsewhere.test'));
});

it('follows a relative next page on the feed\'s own host', function (): void {
    $page = json_decode(fixtureBody('feeds/mexico-beach.json'), true);
    $page['next_rest_url'] = '/wp-json/tribe/events/v1/events/?page=2';
    Http::fake(fn (Request $request) => str_contains($request->url(), 'page=2')
        ? Http::response('{"events":[]}')
        : Http::response($page));

    app(RunImportAction::class)->execute(ImportSource::EventsMexicoBeach);

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://mexicobeach.com/wp-json/tribe/events/v1/events/?page=2'));
});
