<?php

declare(strict_types=1);

use App\Contracts\ConditionsProvider;
use App\Data\Conditions\TideEvent;
use App\Data\ConditionsItem;
use App\Enums\RedTideLevel;
use App\Enums\RipCurrentRisk;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\RedTideSample;
use App\Models\WaterQualitySite;
use App\Services\Conditions\BeachConditionsService;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:00', 'UTC'));   // noon in Chicago
    $this->beach = Beach::factory()->linked(zone: 'FLZ206', grid: 'MOB/111,57', tide: '8729547', water: '8729210', uv: '32541')->create(['county' => 'okaloosa']);
});

/**
 * @return list<string>
 */
function stripItems(Beach $beach): array
{
    return collect(app(ConditionsProvider::class)->forBeach($beach)?->items ?? [])->map(fn (ConditionsItem $i): string => "{$i->label}|{$i->value}|{$i->tone}")->all();
}

it('assembles fresh conditions and leaves stale ones out', function (): void {
    ConditionsReading::factory()->weather('MOB/111,57', temperatureF: 54, observedAt: now()->subHours(4))->create();   // too old
    ConditionsReading::factory()->surfZone('FLZ206', issuedOn: '2026-12-20', days: [RipCurrentRisk::Low, RipCurrentRisk::High])->create();
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now()->subHour())->create();
    ConditionsReading::factory()->uv('32541', index: 3, date: '2026-12-20')->create();   // yesterday's

    $conditions = app(BeachConditionsService::class)->forBeach($this->beach);

    expect($conditions->weather?->temperatureF)->toBeNull()
        ->and($conditions->today->rip)->toBe(RipCurrentRisk::High)->and($conditions->tomorrow)->toBeNull()
        ->and($conditions->water->fahrenheit)->toBe(59.9)->and($conditions->uv)->toBeNull()
        ->and($conditions->flags->agency)->toBe('Okaloosa County Beach Safety')
        ->and($conditions->isEmpty())->toBeFalse();
});

it('uses the coast\'s date late in the evening', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 05:30', 'UTC'));   // 11:30 PM Dec 21 in Chicago
    ConditionsReading::factory()->surfZone('FLZ206', issuedOn: '2026-12-21', days: [RipCurrentRisk::Low, RipCurrentRisk::High])->create();
    ConditionsReading::factory()->uv('32541', index: 3, date: '2026-12-21')->create();

    $conditions = app(BeachConditionsService::class)->forBeach($this->beach);

    expect($conditions->today->rip)->toBe(RipCurrentRisk::Low)->and($conditions->uv->index)->toBe(3);
});

it('fills the strip in order with tones', function (): void {
    ConditionsReading::factory()->alerts('FLZ206', [alertSample('Rip Current Statement', onset: now()->subHour(), ends: now()->addDay())])->create();
    ConditionsReading::factory()->surfZone('FLZ206', issuedOn: '2026-12-21', days: [RipCurrentRisk::High])->create();
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now())->create();

    $snapshot = app(ConditionsProvider::class)->forBeach($this->beach);

    expect(collect($snapshot->items)->map(fn (ConditionsItem $i): string => "{$i->value}|{$i->tone}")->all())
        ->toBe(['Rip Current Statement|danger', 'Rip current: High|danger', 'Water 60°|neutral'])
        ->and($snapshot->placeName)->toBe($this->beach->name);
});

it('shows every kind of reading in the strip', function (): void {
    ConditionsReading::factory()->alerts('FLZ206', [alertSample('High Surf Advisory', onset: now()->addDay(), ends: now()->addDays(2))])->create();
    ConditionsReading::factory()->weather('MOB/111,57', temperatureF: 54, observedAt: now()->subHour())->create();
    ConditionsReading::factory()->uv('32541', index: 7, date: '2026-12-21')->create();
    RedTideSample::factory()->create(['level' => RedTideLevel::Low, 'sampled_on' => '2026-12-18', 'latitude' => $this->beach->latitude, 'longitude' => $this->beach->longitude]);

    expect(stripItems($this->beach))->toBe([
        'Alert|High Surf Advisory from Tue 12 PM|caution',
        'Air|54° Partly Cloudy|neutral',
        'UV|UV 7 High|caution',
        'Red tide|Red tide: Low|caution',
    ]);
});

it('falls back to the forecast for the air and leaves out red tide that is not present', function (): void {
    ConditionsReading::factory()->weather('MOB/111,57', temperatureF: null, observedAt: now()->subHour())->create();
    RedTideSample::factory()->create(['level' => RedTideLevel::NotPresent, 'sampled_on' => '2026-12-18', 'latitude' => $this->beach->latitude, 'longitude' => $this->beach->longitude]);

    expect(stripItems($this->beach))->toBe(['Air|72° Partly Sunny|neutral'])
        ->and(app(BeachConditionsService::class)->forBeach($this->beach)->redTide->level)->toBe(RedTideLevel::NotPresent);
});

it('leaves out alerts that ended, start in more than two days or were read too long ago', function (): void {
    ConditionsReading::factory()->alerts('FLZ206', [
        alertSample('Beach Hazards Statement', onset: now()->subDays(2), ends: now()->subHour()),
        alertSample('Gale Watch', onset: now()->addDays(3), ends: now()->addDays(4)),
    ])->create();
    ConditionsReading::factory()->alerts('FLZ108', [alertSample('Rip Current Statement', onset: now(), ends: now()->addDay())])->create(['fetched_at' => now()->subHours(3)]);
    $other = Beach::factory()->linked(zone: 'FLZ108')->create();

    expect(app(BeachConditionsService::class)->forBeach($this->beach)->alerts)->toBe([])
        ->and(app(BeachConditionsService::class)->forBeach($other)->alerts)->toBe([]);
});

it('lists the next tides and keeps an old water temperature out', function (): void {
    ConditionsReading::factory()->tides('8729547', [
        new TideEvent(now()->subHours(2)->toImmutable(), 0.2, false),
        new TideEvent(now()->addHours(1)->toImmutable(), 1.4, true),
        new TideEvent(now()->addHours(13)->toImmutable(), -0.3, false),
    ])->create();
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now()->subHours(7))->create();

    $conditions = app(BeachConditionsService::class)->forBeach($this->beach);

    expect($conditions->nextTides)->toHaveCount(2)->and($conditions->nextTides[0]->heightFt)->toBe(1.4)
        ->and($conditions->tides->stationName)->toBe('Okaloosa Island')
        ->and($conditions->water)->toBeNull();
});

it('names the active sampling site and when it was updated', function (): void {
    $site = WaterQualitySite::factory()->create();
    $this->beach->update(['water_quality_site_id' => $site->id]);
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now())->create(['fetched_at' => now()->subMinutes(20)]);
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Low])->create(['fetched_at' => now()->subMinutes(5)]);

    $conditions = app(BeachConditionsService::class)->forBeach($this->beach->fresh());

    expect($conditions->waterQualitySite->id)->toBe($site->id)
        ->and($conditions->updatedAt->toIso8601String())->toBe(now()->subMinutes(5)->toImmutable()->toIso8601String());
});

it('has nothing to show for a beach without readings', function (): void {
    expect(app(BeachConditionsService::class)->forBeach($this->beach)->isEmpty())->toBeTrue()
        ->and(app(ConditionsProvider::class)->forBeach($this->beach))->toBeNull();
});
