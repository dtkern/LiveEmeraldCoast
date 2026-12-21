<?php

declare(strict_types=1);

use App\Data\Conditions\SurfZoneDay;
use App\Data\Conditions\SurfZoneForecast;
use App\Enums\RipCurrentRisk;
use Carbon\CarbonImmutable;

it('answers a date from the issue date, never a stale today', function (): void {
    $forecast = new SurfZoneForecast('FLZ108', CarbonImmutable::parse('2026-12-21'), [daySample('Today', RipCurrentRisk::Moderate), daySample('Tuesday', RipCurrentRisk::High)]);

    expect($forecast->forDate(CarbonImmutable::parse('2026-12-21'))->rip)->toBe(RipCurrentRisk::Moderate)
        ->and($forecast->forDate(CarbonImmutable::parse('2026-12-22 23:30'))->rip)->toBe(RipCurrentRisk::High)
        ->and($forecast->forDate(CarbonImmutable::parse('2026-12-23')))->toBeNull()
        ->and($forecast->forDate(CarbonImmutable::parse('2026-12-20')))->toBeNull();
});

it('reads NWS texts and drops N/A', function (): void {
    expect(RipCurrentRisk::fromNws(' high '))->toBe(RipCurrentRisk::High)
        ->and(RipCurrentRisk::fromNws('N/A'))->toBeNull()
        ->and(RipCurrentRisk::Moderate)->label()->toBe('Moderate')->tone()->toBe('caution')
        ->and(SurfZoneDay::fromNws(['period' => 'Today', 'rip' => 'Low', 'surf' => 'N/A', 'uv' => null, 'wtemp' => ' in the 60s ']))
        ->surf->toBeNull()->uv->toBeNull()->waterTemperature->toBe('in the 60s');
});

it('survives a round trip through its array', function (): void {
    $forecast = new SurfZoneForecast('FLZ206', CarbonImmutable::parse('2026-12-21'), [daySample('Today', RipCurrentRisk::Low)]);

    expect(SurfZoneForecast::fromArray($forecast->toArray()))->toEqual($forecast);
});
