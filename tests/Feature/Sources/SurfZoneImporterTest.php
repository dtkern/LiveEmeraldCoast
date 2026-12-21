<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\Conditions\SurfZoneForecast;
use App\Enums\ConditionsKind;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Enums\RipCurrentRisk;
use App\Repositories\ConditionsReadingRepository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('stores today and tomorrow per surf zone', function (): void {
    Http::fake([
        'mapservices.weather.noaa.gov/*/FeatureServer/0/query*' => Http::response(fixtureBody('nws/beachforecast-day1.json')),
        'mapservices.weather.noaa.gov/*/FeatureServer/1/query*' => Http::response(fixtureBody('nws/beachforecast-day2.json')),
    ]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsSurfZone);
    $readings = app(ConditionsReadingRepository::class);
    $forecast = SurfZoneForecast::fromArray($readings->find(ConditionsKind::SurfZone, 'FLZ206')->payload);

    expect($run->updated)->toBe(6)
        ->and($forecast->issuedOn->toDateString())->toBe('2026-12-21')
        ->and($forecast->days[0])->period->toBe('Today')->rip->toBe(RipCurrentRisk::Low)->surf->toBe('Around 1 foot.')->uv->toBe('Moderate')->waterTemperature->toBe('in the upper 50s')
        ->and($forecast->days[1])->period->toBe('Tuesday')->rip->toBe(RipCurrentRisk::High)->surf->toBe('3 to 5 feet.')->uv->toBeNull()
        ->and($readings->find(ConditionsKind::SurfZone, 'FL_NOSRF'))->toBeNull()
        ->and($readings->find(ConditionsKind::SurfZone, 'ALZ265'))->toBeNull()
        ->and($readings->find(ConditionsKind::SurfZone, 'FLZ108'))->not->toBeNull();
    Http::assertSent(fn (Request $r): bool => str_contains(urldecode($r->url()), "siteid IN ('mob','tae')") && str_contains($r->url(), 'returnGeometry=false'));
});

it('keeps a one-day forecast for a zone missing from day 2', function (): void {
    Http::fake([
        'mapservices.weather.noaa.gov/*/FeatureServer/0/query*' => Http::response(fixtureBody('nws/beachforecast-day1.json')),
        'mapservices.weather.noaa.gov/*/FeatureServer/1/query*' => Http::response(fixtureWithout('nws/beachforecast-day2.json', 'id', 'flz206')),
    ]);

    app(RunImportAction::class)->execute(ImportSource::NwsSurfZone);

    expect(SurfZoneForecast::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::SurfZone, 'FLZ206')->payload)->days)->toHaveCount(1);
});

it('fails when the map service has no surf zone rows', function (): void {
    Http::fake(['mapservices.weather.noaa.gov/*' => Http::response(['features' => [['attributes' => ['id' => 'FL_NOSRF']]]])]);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsSurfZone);

    expect($run->status)->toBe(ImportRunStatus::Failed)->and($run->error)->toContain('no surf zone rows');
});
