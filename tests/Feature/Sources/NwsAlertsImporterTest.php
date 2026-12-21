<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\Conditions\WeatherAlerts;
use App\Enums\ConditionsKind;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Repositories\ConditionsReadingRepository;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 16:00', 'UTC'));
    Http::fake(['api.weather.gov/alerts/active*' => Http::response(fixtureBody('nws/alerts-point-destin.json'))]);
});

it('stores the zone\'s alerts with their real end', function (): void {
    Beach::factory()->create(['nws_zone' => 'FLZ206']);

    $run = app(RunImportAction::class)->execute(ImportSource::NwsAlerts);
    $alert = WeatherAlerts::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Alerts, 'FLZ206')->payload)->alerts[0];

    expect($run->updated)->toBe(1)
        ->and($alert->event)->toBe('Rip Current Statement')->and($alert->severity)->toBe('Moderate')
        ->and($alert->endsAt->toIso8601String())->toBe('2026-12-25T00:00:00+00:00')
        ->and($alert->isCurrent(now()->toImmutable()))->toBeTrue()
        ->and($alert->startsLater(now()->toImmutable()))->toBeTrue()
        ->and($alert->isCurrent(CarbonImmutable::parse('2026-12-25 01:00', 'UTC')))->toBeFalse();
});

it('writes an empty list for a zone without alerts', function (): void {
    Beach::factory()->create(['nws_zone' => 'FLZ206']);
    Beach::factory()->create(['nws_zone' => 'FLZ108']);
    Beach::factory()->hidden()->create(['nws_zone' => 'FLZ999']);

    app(RunImportAction::class)->execute(ImportSource::NwsAlerts);
    $readings = app(ConditionsReadingRepository::class);

    expect(WeatherAlerts::fromArray($readings->find(ConditionsKind::Alerts, 'FLZ108')->payload)->alerts)->toBe([])
        ->and($readings->find(ConditionsKind::Alerts, 'FLZ999'))->toBeNull();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r): bool => str_contains(urldecode($r->url()), 'zone=FLZ108,FLZ206'));
});

it('does nothing before any beach is linked', function (): void {
    Beach::factory()->create();

    expect(app(RunImportAction::class)->execute(ImportSource::NwsAlerts)->updated)->toBe(0);
    Http::assertNothingSent();
});
