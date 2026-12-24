<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ActivityCategory;
use App\Enums\ActivitySource;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Models\Activity;
use App\Models\Town;
use App\Repositories\ActivityRepository;
use App\Services\Sources\SourceHealth;
use App\Services\Sources\Viator\ViatorImporter;
use Carbon\CarbonInterval;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    config(['lec.activities.areas' => [['viator' => 'Destin', 'town' => 'destin']]]);
});

function fakeViator(string $search = 'viator/search-destin.json'): void
{
    Http::fake([
        'api.viator.com/partner/destinations' => Http::response(fixtureBody('viator/destinations.json')),
        'api.viator.com/partner/products/search*' => Http::response(fixtureBody($search)),
    ]);
}

it('turns a destination search into activities with categories, towns and the booking link', function (): void {
    fakeViator();
    $result = app(ViatorImporter::class)->import();
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), '/products/search')
        && $r->hasHeader('exp-api-key', 'test-viator-key') && $r->header('Accept')[0] === 'application/json;version=2.0'
        && $r->header('Accept-Language')[0] === 'en-US'
        && str_contains($r->url(), 'campaign-value=lec')
        && $r['filtering']['destination'] === '50001'
        && $r['sorting'] === ['sort' => 'TRAVELER_RATING', 'order' => 'DESCENDING']
        && $r['pagination'] === ['start' => 1, 'count' => 30] && $r['currency'] === 'USD');
    $dolphins = Activity::where('external_id', '10001P1')->first();
    expect($result->created)->toBe(9)
        ->and($dolphins)->category->toBe(ActivityCategory::Dolphins)->source->toBe(ActivitySource::Viator)
        ->town->slug->toBe('destin')->slug->toBe('sunset-dolphin-cruise-in-destin-harbor')
        ->rating->toBe('4.9')->review_count->toBe(812)->price_from->toBe('39.00')->currency->toBe('USD')->duration_minutes->toBe(90)
        ->image_url->toBe('https://media-cdn.tripadvisor.com/media/attractions-splice-spp-720x480/00/00/10001p1.jpg')
        ->booking_url->toBe('https://www.viator.com/tours/Destin/Sunset-Dolphin-Cruise-in-Destin-Harbor/d50001-10001P1?mcid=42383&pid=P00000000&medium=api&api_version=2.0')
        ->and((string) $dolphins->latitude)->toBe('30.3935000')
        ->and(Activity::where('external_id', '10003P3')->first())->category->toBe(ActivityCategory::Cruises)->duration_minutes->toBe(120)
        ->and(app(ActivityRepository::class)->listed()->count())->toBe(9);
});

it('runs as the viator source only with a key', function (): void {
    fakeViator();
    expect(app(RunImportAction::class)->execute(ImportSource::Viator))->status->toBe(ImportRunStatus::Succeeded)
        ->and(ImportSource::Viator->label())->toBe('Things to do (Viator)')
        ->and(ImportSource::Viator->credit())->toBe('Viator')
        ->and(ImportSource::Viator->schedule())->toBe('40 4 * * *')
        ->and(ImportSource::Viator->staleAfterMinutes())->toBe(2880)
        ->and(ImportSource::Viator->isEnabled())->toBeTrue();
    config(['lec.sources.viator.enabled' => false]);
    expect(app(SourceHealth::class)->of(ImportSource::Viator)->problem)->toBe('Not connected.');
});

it('takes the destination nearest the town when names repeat', function (): void {
    fakeViator();
    app(ViatorImporter::class)->import();
    Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/products/search') && $r['filtering']['destination'] === '50004');
});

it('warns about a destination it cannot find and imports the rest', function (): void {
    config(['lec.activities.areas' => [['viator' => 'Destin', 'town' => 'destin'], ['viator' => 'Navarre', 'town' => 'navarre']]]);
    fakeViator();
    $result = app(ViatorImporter::class)->import();
    expect($result->warnings)->toContain('No Viator destination named Navarre.')->and($result->created)->toBe(9);
});

it('fails on a refused key without touching activities', function (): void {
    $activity = Activity::factory()->create();
    Http::fake(['api.viator.com/*' => Http::response(fixtureBody('viator/error-401.json'), 401)]);
    expect(fn () => app(ViatorImporter::class)->import())->toThrow(SourceException::class, 'Viator refused the API key.')
        ->and($activity->fresh()->missing_since)->toBeNull();
});

it('retries a rate-limited search once after Retry-After, then fails', function (): void {
    Http::fake([
        'api.viator.com/partner/destinations' => Http::response(fixtureBody('viator/destinations.json')),
        'api.viator.com/partner/products/search*' => Http::sequence()
            ->push(['code' => 'TOO_MANY_REQUESTS'], 429, ['Retry-After' => '2'])
            ->push(fixtureBody('viator/search-destin.json'))
            ->push(['code' => 'TOO_MANY_REQUESTS'], 429, ['Retry-After' => '2'])
            ->push(['code' => 'TOO_MANY_REQUESTS'], 429, ['Retry-After' => '2']),
    ]);
    expect(app(ViatorImporter::class)->import()->created)->toBe(9);
    expect(fn () => app(ViatorImporter::class)->import())->toThrow(SourceException::class, 'HTTP 429');
});

it('hides products that drop out of the top results and keeps the owner\'s locks', function (): void {
    $kept = json_decode(fixtureBody('viator/search-destin.json'), true);
    $kept['products'] = array_values(array_filter($kept['products'], fn (array $p): bool => $p['productCode'] !== '10002P2'));
    Http::fake([
        'api.viator.com/partner/destinations' => Http::response(fixtureBody('viator/destinations.json')),
        'api.viator.com/partner/products/search*' => Http::sequence()->push(fixtureBody('viator/search-destin.json'))->push($kept),
    ]);
    app(ViatorImporter::class)->import();
    $tour = Activity::where('external_id', '10009P9')->first();
    $tour->update(['title' => 'Ghost Walk', 'locked_fields' => ['title']]);
    $result = app(ViatorImporter::class)->import();
    expect($result)->hidden->toBe(1)->unchanged->toBe(8)
        ->and(Activity::where('external_id', '10002P2')->first()->missing_since)->not->toBeNull()
        ->and($tour->fresh()->title)->toBe('Ghost Walk')
        ->and(app(ActivityRepository::class)->listed()->count())->toBe(8);
});

it('refuses an empty answer while 30 or more are on file', function (): void {
    Activity::factory()->count(30)->create();
    fakeViator('viator/search-empty.json');
    expect(fn () => app(ViatorImporter::class)->import())
        ->toThrow(SourceException::class, 'Viator answered 0 activities, fewer than half of the 30 on file; nothing was changed.');
});

it('lists activities only while Viator is connected, in visible towns, nearest first', function (): void {
    fakeViator();
    app(ViatorImporter::class)->import();
    $repository = app(ActivityRepository::class);
    expect($repository->nearby(30.3935, -86.4958, 10.0, 3))->toHaveCount(3)
        ->and($repository->inTowns([Town::where('slug', 'destin')->value('id')])->count())->toBe(9)
        ->and($repository->findListedBySlug('sunset-dolphin-cruise-in-destin-harbor'))->not->toBeNull();
    config(['lec.sources.viator.enabled' => false]);
    expect($repository->listed()->count())->toBe(0);
});

it('waits at most a minute for Viator\'s Retry-After', function (): void {
    Http::fake([
        'api.viator.com/partner/destinations' => Http::response(fixtureBody('viator/destinations.json')),
        'api.viator.com/partner/products/search*' => Http::sequence()
            ->push(['code' => 'TOO_MANY_REQUESTS'], 429, ['Retry-After' => '3600'])
            ->push(fixtureBody('viator/search-destin.json')),
    ]);

    app(ViatorImporter::class)->import();

    Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalSeconds > 3000, 0);
    Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalSeconds === 60.0, 1);
});
