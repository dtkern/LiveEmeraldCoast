<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\Conditions\TidePredictions;
use App\Enums\ConditionsKind;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Repositories\ConditionsReadingRepository;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('stores high and low tides in UTC and lists the next ones', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Beach::factory()->create(['tide_station' => '8729210']);
    Beach::factory()->create(['tide_station' => '8729210']);
    Http::fake(['api.tidesandcurrents.noaa.gov/*' => Http::response(fixtureBody('noaa/predictions-hilo-8729210.json'))]);

    $run = app(RunImportAction::class)->execute(ImportSource::NoaaTides);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r): bool => $r['time_zone'] === 'gmt' && $r['interval'] === 'hilo' && $r['begin_date'] === '20261221'
        && $r['datum'] === 'MLLW' && $r['units'] === 'english' && $r['application'] === 'LiveEmeraldCoast');
    $predictions = TidePredictions::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Tides, '8729210')->payload);
    $next = $predictions->upcoming(now()->toImmutable());

    expect($run->updated)->toBe(1)
        ->and($predictions->stationName)->toBe('Panama City Beach')
        ->and($next[0])->isHigh->toBeTrue()->heightFt->toBe(1.692)
        ->and($next[0]->at->setTimezone('America/Chicago')->format('D g:i A'))->toBe('Mon 11:14 AM')
        ->and($next[1])->isHigh->toBeFalse()->heightFt->toBe(-0.723)
        ->and(count($next))->toBe(4);
});

it('fails when CO-OPS has no tides for any station', function (): void {
    Beach::factory()->create(['tide_station' => '8729210']);
    Http::fake(['api.tidesandcurrents.noaa.gov/*' => Http::response(fixtureBody('noaa/water-temperature-no-data.json'))]);

    $run = app(RunImportAction::class)->execute(ImportSource::NoaaTides);

    expect($run->status)->toBe(ImportRunStatus::Failed)->and($run->error)->toContain('No data was found');
});

it('does nothing without a tide station', function (): void {
    expect(app(RunImportAction::class)->execute(ImportSource::NoaaTides)->status)->toBe(ImportRunStatus::Succeeded);
    Http::assertNothingSent();
});
