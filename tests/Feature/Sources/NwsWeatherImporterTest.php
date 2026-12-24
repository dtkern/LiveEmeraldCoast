<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\Conditions\WeatherReading;
use App\Enums\ConditionsKind;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Repositories\ConditionsReadingRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 16:00', 'UTC'));
    $this->beach = Beach::factory()->create(['slug' => 'destin-test', 'latitude' => 30.3935, 'longitude' => -86.4958]);
    Http::fake([
        'api.weather.gov/points/30.3935,-86.4958' => Http::response(fixtureBody('nws/points-destin.json')),
        'api.weather.gov/gridpoints/MOB/111,57/stations*' => Http::response(fixtureBody('nws/stations-destin.json')),
        'api.weather.gov/stations/KDTS/observations/latest' => Http::response(fixtureBody('nws/observation-latest-KDTS.json')),
        'api.weather.gov/gridpoints/MOB/111,57/forecast' => Http::response(fixtureBody('nws/forecast-destin.json')),
        'api.weather.gov/alerts/active*' => Http::response(fixtureBody('nws/alerts-point-destin.json')),
    ]);
});

it('links a beach to its NWS grid, zone and station', function (): void {
    app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($this->beach->fresh())->nws_office->toBe('MOB')->nws_grid_x->toBe(111)->nws_grid_y->toBe(57)->nws_zone->toBe('FLZ206')->nws_station->toBe('KDTS')
        ->nws_linked_at->toEqual(now()->toImmutable());
});

it('stores the weather in °F and mph with today\'s forecast', function (): void {
    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);
    $weather = WeatherReading::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Weather, 'MOB/111,57')->payload);

    expect($run->updated)->toBe(1)
        ->and($weather)->temperatureF->toBe(54)->description->toBe('Clear')->windMph->toBe(6)->windDirection->toBe('E')->station->toBe('KDTS')
        ->and($weather->observedAt->toIso8601String())->toBe('2026-12-21T15:30:00+00:00')
        ->and($weather->today)->name->toBe('Today')->temperatureF->toBe(63)->shortForecast->toBe('Partly Sunny');
});

it('takes the forecast period that has not ended yet', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 01:00', 'UTC'));   // 7 pm in Destin: "Today" ended at 6 pm

    app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect(WeatherReading::fromArray(ConditionsReading::first()->payload)->today->name)->toBe('Tonight');
});

it('reads one gridpoint for beaches that share it', function (): void {
    Beach::factory()->create(['latitude' => 30.3935, 'longitude' => -86.4958]);
    Beach::factory()->hidden()->create(['nws_office' => 'TAE', 'nws_grid_x' => 1, 'nws_grid_y' => 1, 'nws_station' => 'KPAM', 'nws_linked_at' => now()]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($run->updated)->toBe(1)->and(ConditionsReading::count())->toBe(1);
    Http::assertSentCount(2 * 2 + 2);   // two beaches linked (point and stations each), one observation, one forecast
});

it('keeps the last reading when NWS fails', function (): void {
    // A gridpoint none of the beforeEach fakes answers, so the catch-all 503 below does.
    ConditionsReading::factory()->weather('MOB/99,99', temperatureF: 70)->create();
    $this->beach->update(['nws_office' => 'MOB', 'nws_grid_x' => 99, 'nws_grid_y' => 99, 'nws_station' => 'KXXX', 'nws_linked_at' => now()]);
    Http::fake(['api.weather.gov/*' => Http::response('Service Unavailable', 503)]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($run->status)->toBe(ImportRunStatus::Failed)
        ->and(WeatherReading::fromArray(ConditionsReading::first()->payload)->temperatureF)->toBe(70);
});

it('keeps the last reading when NWS answers with neither an observation nor a forecast', function (): void {
    ConditionsReading::factory()->weather('MOB/98,98', temperatureF: 70)->create();
    $this->beach->update(['nws_office' => 'MOB', 'nws_grid_x' => 98, 'nws_grid_y' => 98, 'nws_station' => 'KYYY', 'nws_linked_at' => now()]);
    Http::fake([
        'api.weather.gov/stations/KYYY/observations/latest' => Http::response(['type' => 'Feature']),
        'api.weather.gov/gridpoints/MOB/98,98/forecast' => Http::response(['properties' => []]),
    ]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($run->status)->toBe(ImportRunStatus::Failed)
        ->and(WeatherReading::fromArray(ConditionsReading::first()->payload)->temperatureF)->toBe(70);
});

it('goes on with the other gridpoints when one fails', function (): void {
    Beach::factory()->create(['nws_office' => 'MOB', 'nws_grid_x' => 99, 'nws_grid_y' => 99, 'nws_station' => 'KXXX', 'nws_linked_at' => now()]);
    Http::fake(['api.weather.gov/*' => Http::response('Service Unavailable', 503)]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($run->status)->toBe(ImportRunStatus::Succeeded)->and($run->updated)->toBe(1)
        ->and($run->warnings)->toHaveCount(1)->and($run->warnings[0])->toContain('MOB/99,99');
});

it('warns about a beach it cannot link', function (): void {
    $lost = Beach::factory()->create(['name' => 'Lost Beach', 'latitude' => 30.1, 'longitude' => -85.9]);
    Http::fake(['api.weather.gov/points/*' => Http::response(['title' => 'Not Found'], 404)]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($run->status)->toBe(ImportRunStatus::Succeeded)
        ->and($run->warnings)->toContain('Could not link Lost Beach: NWS HTTP 404')
        ->and($lost->fresh()->nws_linked_at)->toBeNull();
});

it('links a beach again after 30 days', function (): void {
    $this->beach->update(['nws_office' => 'TAE', 'nws_grid_x' => 1, 'nws_grid_y' => 1, 'nws_zone' => 'FLZ000', 'nws_station' => 'KOLD', 'nws_linked_at' => now()->subDays(31)]);

    app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($this->beach->fresh())->nws_office->toBe('MOB')->nws_station->toBe('KDTS');
});

it('leaves out a marine forecast zone and says how to fix it', function (): void {
    $offshore = Beach::factory()->create(['name' => 'Waterline Beach', 'latitude' => 29.942, 'longitude' => -85.4118]);
    $point = json_decode(fixtureBody('nws/points-destin.json'), true);
    $point['properties']['forecastZone'] = 'https://api.weather.gov/zones/forecast/GMZ751';
    Http::fake(['api.weather.gov/points/29.942,-85.4118' => Http::response($point)]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect($offshore->fresh())->nws_office->toBe('MOB')->nws_zone->toBeNull()
        ->and($run->warnings)->toContain('Waterline Beach: NWS puts its center offshore, so it gets no alerts or surf forecast. Move the center onto the sand.');
});

it('keeps the forecast periods that have not ended', function (): void {
    app(RunImportAction::class)->execute(ImportSource::NwsWeather);
    $weather = WeatherReading::fromArray(ConditionsReading::first()->payload);

    expect(array_map(fn ($period): string => $period->name, $weather->periods))->toBe(['Today', 'Tonight', 'Tuesday'])
        ->and($weather->periods[2])->temperatureF->toBe(69)->shortForecast->toBe('Showers And Thunderstorms')->isDaytime->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2026-12-22 01:00', 'UTC'));
    app(RunImportAction::class)->execute(ImportSource::NwsWeather);

    expect(array_map(fn ($period): string => $period->name, WeatherReading::fromArray(ConditionsReading::first()->payload)->periods))->toBe(['Tonight', 'Tuesday']);
});
