<?php

declare(strict_types=1);

use App\Actions\Event\SaveEventAction;
use App\Actions\ImportRun\RunImportAction;
use App\Enums\EventStatus;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\Event;
use App\Services\Sources\Events\TicketmasterImporter;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\Client\Request;

beforeEach(fn () => $this->seed(AreaSeeder::class));

it('imports the coast\'s Ticketmaster events', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Http::fake(['app.ticketmaster.com/*' => Http::response(fixtureBody('ticketmaster/search-destin.json'))]);
    $run = app(RunImportAction::class)->execute(ImportSource::Ticketmaster);
    expect($run->status)->toBe(ImportRunStatus::Succeeded)->and($run->created)->toBe(3)
        ->and(Event::where('external_id', 'vvG1fZ9KpQx7Lm')->first())
        ->town->slug->toBe('pensacola')->starts_at->toDateTimeString()->toBe('2027-02-14 01:30:00')
        ->end_is_estimated->toBeTrue()->price_text->toBe('$45–$125')->slug->toBe('the-saltwater-sound-gulf-coast-tour-2027-02-13')
        ->image_url->toBe('https://s1.ticketm.net/dam/a/3f1/0b6c2d1e-7a4f-4c8e-9b21-5d7e3a9c03f1_1876541_RETINA_LANDSCAPE_16_9.jpg')
        ->description->toBe('All bags are subject to search. No re-entry.')
        ->and(Event::where('external_id', 'Z7r9jZ1A7kPqE')->first())->status->toBe(EventStatus::Canceled)->town->slug->toBe('destin')
        ->and(Event::where('external_id', 'G5vYZb4kLs0Ta')->first())
        ->is_all_day->toBeTrue()->starts_at->toDateTimeString()->toBe('2027-04-22 05:00:00')->town->slug->toBe('panama-city-beach')
        ->ends_at->toDateTimeString()->toBe('2027-04-26 04:59:59');
    Http::assertSent(fn (Request $r): bool => $r['geoPoint'] === 'dj6kzszwv' && $r['radius'] === '75' && $r['apikey'] === 'test-key'
        && $r['unit'] === 'miles' && $r['countryCode'] === 'US' && $r['sort'] === 'date,asc' && $r['size'] === '200' && $r['page'] === '0'
        && $r['startDateTime'] === '2026-12-21T12:00:00Z' && $r['endDateTime'] === '2027-06-19T12:00:00Z');
});

it('reports a refused key', function (): void {
    Http::fake(['app.ticketmaster.com/*' => Http::response(fixtureBody('ticketmaster/error-invalid-key.json'), 401)]);
    expect(app(RunImportAction::class)->execute(ImportSource::Ticketmaster))
        ->status->toBe(ImportRunStatus::Failed)->error->toContain('the API key was refused (Invalid ApiKey)');
});

it('reports a used-up quota and an answer that is not JSON', function (): void {
    Http::fakeSequence('app.ticketmaster.com/*')->pushStatus(429)->pushStatus(429)->pushStatus(429)->push('<html>oops</html>');
    expect(app(RunImportAction::class)->execute(ImportSource::Ticketmaster))
        ->error->toBe('SourceException: Events (Ticketmaster): the daily request quota is used up.')
        ->and(app(RunImportAction::class)->execute(ImportSource::Ticketmaster))
        ->error->toBe('SourceException: Events (Ticketmaster): not a valid JSON answer');
});

it('keeps the events on file when Ticketmaster answers with none', function (): void {
    Event::factory()->count(6)->imported(ImportSource::Ticketmaster)->create();
    Http::fake(['app.ticketmaster.com/*' => Http::response(fixtureBody('ticketmaster/search-empty.json'))]);
    expect(app(RunImportAction::class)->execute(ImportSource::Ticketmaster))->error->toContain('returned no upcoming events; keeping the 6 on file')
        ->and(Event::whereNotNull('missing_since')->count())->toBe(0);
});

it('keeps owner edits and hides what Ticketmaster stopped returning', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Http::fakeSequence('app.ticketmaster.com/*')
        ->push(fixtureBody('ticketmaster/search-destin.json'))
        ->push(fixtureWithoutPath('ticketmaster/search-destin.json', '_embedded.events', 'Z7r9jZ1A7kPqE'))
        ->push(fixtureBody('ticketmaster/search-destin.json'));
    $import = fn () => app(RunImportAction::class)->execute(ImportSource::Ticketmaster);

    $import();
    app(SaveEventAction::class)->execute(Event::where('external_id', 'vvG1fZ9KpQx7Lm')->first(), ['title' => 'Saltwater Sound in Pensacola']);
    $run = $import();
    expect($run->hidden)->toBe(1)
        ->and(Event::where('external_id', 'vvG1fZ9KpQx7Lm')->value('title'))->toBe('Saltwater Sound in Pensacola')
        ->and(Event::where('external_id', 'Z7r9jZ1A7kPqE')->first()->missing_since)->not->toBeNull();

    $import();
    expect(Event::where('external_id', 'Z7r9jZ1A7kPqE')->first()->missing_since)->toBeNull()
        ->and(Event::where('external_id', 'vvG1fZ9KpQx7Lm')->value('title'))->toBe('Saltwater Sound in Pensacola');
});

it('pages through the results and stops before the 1000th', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    $page = function (int $number, int $totalPages): string {
        /** @var array<string, mixed> $body */
        $body = json_decode(fixtureBody('ticketmaster/search-destin.json'), true);
        $body['_embedded']['events'] = array_map(function (array $event) use ($number): array {
            $event['id'] .= "-p{$number}";

            return $event;
        }, $body['_embedded']['events']);
        $body['page'] = ['size' => 200, 'totalElements' => 9999, 'totalPages' => $totalPages, 'number' => $number];

        return json_encode($body);
    };
    Http::fakeSequence('app.ticketmaster.com/*')->push($page(0, 50))->push($page(1, 50))->push($page(2, 50))->push($page(3, 50))->push($page(4, 50));
    $run = app(RunImportAction::class)->execute(ImportSource::Ticketmaster);
    expect($run->created)->toBe(15);
    Http::assertSentCount(5);
});

it('maps dates, the price and the picture of a Ticketmaster event', function (): void {
    $base = ['id' => 'e1', 'name' => 'Show', 'dates' => ['start' => ['localDate' => '2027-03-01', 'dateTime' => '2027-03-02T01:00:00Z', 'timeTBA' => false, 'noSpecificTime' => false], 'status' => ['code' => 'postponed']]];
    $tba = array_replace_recursive($base, ['dates' => ['start' => ['timeTBA' => true]]]);
    $noDate = ['id' => 'e2', 'name' => 'Later', 'dates' => ['start' => ['dateTBD' => true]]];
    $priced = [...$base, 'priceRanges' => [['currency' => 'USD', 'min' => 30.0, 'max' => 30.0]], 'images' => [
        ['ratio' => '4_3', 'url' => 'https://img.test/wide.jpg', 'width' => 2048, 'fallback' => false],
        ['ratio' => '16_9', 'url' => 'https://img.test/small.jpg', 'width' => 320, 'fallback' => false],
    ], '_embedded' => ['venues' => [['name' => 'Hall', 'location' => ['latitude' => 30.4, 'longitude' => -86.5]]]]];

    expect(TicketmasterImporter::map($base))->status->toBe(EventStatus::Postponed)->isAllDay->toBeFalse()
        ->and(TicketmasterImporter::map($base)->startsAt->toIso8601ZuluString())->toBe('2027-03-02T01:00:00Z')
        ->and(TicketmasterImporter::map($tba))->isAllDay->toBeTrue()
        ->and(TicketmasterImporter::map($tba)->startsAt->toIso8601ZuluString())->toBe('2027-03-01T06:00:00Z')
        ->and(TicketmasterImporter::map($noDate))->toBeNull()
        ->and(TicketmasterImporter::map($priced))->priceText->toBe('$30')->imageUrl->toBe('https://img.test/wide.jpg')
        ->venueName->toBe('Hall')->latitude->toBe(30.4);
});

it('warns about events without a date yet', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    /** @var array<string, mixed> $body */
    $body = json_decode(fixtureBody('ticketmaster/search-destin.json'), true);
    $body['_embedded']['events'][] = ['id' => 'tbd', 'name' => 'Big Tour', 'dates' => ['start' => ['dateTBD' => true]]];
    Http::fake(['app.ticketmaster.com/*' => Http::response(json_encode($body))]);
    expect(app(RunImportAction::class)->execute(ImportSource::Ticketmaster)->warnings)->toContain('Skipped Big Tour: no date yet.');
});

it('marks a show whose time is not announced as time TBA', function (): void {
    $base = ['id' => 'e1', 'name' => 'Show', 'dates' => ['start' => ['localDate' => '2027-03-01', 'dateTime' => '2027-03-02T01:00:00Z', 'timeTBA' => false, 'noSpecificTime' => false]]];
    $tba = array_replace_recursive($base, ['dates' => ['start' => ['timeTBA' => true]]]);
    $noSpecificTime = array_replace_recursive($base, ['dates' => ['start' => ['noSpecificTime' => true]]]);

    expect(TicketmasterImporter::map($base))->timeTba->toBeFalse()
        ->and(TicketmasterImporter::map($tba))->timeTba->toBeTrue()->isAllDay->toBeTrue()
        ->and(TicketmasterImporter::map($noSpecificTime))->timeTba->toBeFalse()->isAllDay->toBeTrue();
});

it('stores time TBA on the imported event', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Http::fake(['app.ticketmaster.com/*' => Http::response(fixtureBody('ticketmaster/search-destin.json'))]);

    app(RunImportAction::class)->execute(ImportSource::Ticketmaster);

    expect(Event::where('external_id', 'G5vYZb4kLs0Ta')->first()->time_tba)->toBeTrue()
        ->and(Event::where('external_id', 'vvG1fZ9KpQx7Lm')->first()->time_tba)->toBeFalse();
});
