<?php

declare(strict_types=1);

use App\Data\Conditions\ForecastPeriod;
use App\Data\Conditions\WeatherReading;
use App\Data\Newsletter\OutlookDay;
use App\Enums\ConditionsKind;
use App\Enums\RipCurrentRisk;
use App\Models\Area;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\Town;
use App\Services\Newsletter\NewsletterWeek;
use App\Services\Newsletter\WeekendOutlook;
use Carbon\CarbonImmutable;

/**
 * A daytime and a night period for a Central date.
 */
function periodsFor(string $date, int $high, string $sky): array
{
    $day = CarbonImmutable::parse($date.' 06:00', 'America/Chicago');

    return [
        new ForecastPeriod($day->format('l'), $high, $sky, true, $day->utc(), $day->addHours(12)->utc()),
        new ForecastPeriod($day->format('l').' Night', $high - 10, 'Mostly Clear', false, $day->addHours(12)->utc(), $day->addHours(24)->utc()),
    ];
}

function weekendWeather(string $station, ?CarbonImmutable $fetchedAt = null): ConditionsReading
{
    $periods = [...periodsFor('2027-01-08', 68, 'Partly Sunny'), ...periodsFor('2027-01-09', 71, 'Sunny'), ...periodsFor('2027-01-10', 66, 'Chance Showers')];
    $reading = new WeatherReading(60, 'Clear', 5, 'N', now()->toImmutable(), $periods[0], 'KDTS', $periods);

    return ConditionsReading::factory()->create([
        'kind' => ConditionsKind::Weather,
        'station' => $station,
        'payload' => $reading->toArray(),
        'fetched_at' => $fetchedAt ?? now(),
    ]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 06:00', 'America/Chicago'));
    $this->town = Town::factory()->create();
    $this->area = Area::factory()->create();
    $this->area->towns()->attach($this->town);
    $this->week = NewsletterWeek::upcoming(CarbonImmutable::now());
});

it('gives Friday to Sunday from the forecast, and the rip risk where the surf forecast covers it', function (): void {
    $beach = Beach::factory()->linked()->create(['town_id' => $this->town->id]);
    $this->area->update(['newsletter_beach_id' => $beach->id]);
    weekendWeather('MOB/111,57');
    ConditionsReading::factory()->surfZone('FLZ206', '2027-01-07', [RipCurrentRisk::Low, RipCurrentRisk::Moderate])->create();

    $days = app(WeekendOutlook::class)->forArea($this->area->fresh(), $this->week);

    expect(array_map(fn (OutlookDay $day): string => $day->label, $days))->toBe(['Friday', 'Saturday', 'Sunday'])
        ->and($days[0])->highF->toBe(68)->shortForecast->toBe('Partly Sunny')->rip->toBe(RipCurrentRisk::Moderate)
        ->and($days[1])->highF->toBe(71)->shortForecast->toBe('Sunny')->rip->toBeNull()
        ->and($days[2])->highF->toBe(66)->rip->toBeNull();
});

it('falls back to the first beach with weather data when the area has none picked', function (): void {
    Beach::factory()->create(['town_id' => $this->town->id, 'name' => 'Aardvark Beach']);   // no NWS data
    Beach::factory()->linked(grid: 'MOB/1,1')->create(['town_id' => $this->town->id, 'name' => 'Zebra Beach']);
    Beach::factory()->linked(grid: 'MOB/2,2')->create(['town_id' => $this->town->id, 'name' => 'Henderson Beach']);
    Beach::factory()->linked(grid: 'MOB/3,3')->hidden()->create(['town_id' => $this->town->id, 'name' => 'Beach Hidden']);
    weekendWeather('MOB/2,2');

    expect(app(WeekendOutlook::class)->forArea($this->area, $this->week))->toHaveCount(3);
});

it('returns nothing for an area without a beach', function (): void {
    expect(app(WeekendOutlook::class)->forArea($this->area, $this->week))->toBe([]);
});

it('returns nothing for a forecast older than 12 hours', function (): void {
    Beach::factory()->linked()->create(['town_id' => $this->town->id]);
    weekendWeather('MOB/111,57', now()->subHours(13)->toImmutable());

    expect(app(WeekendOutlook::class)->forArea($this->area, $this->week))->toBe([]);
});

it('leaves out a day the forecast does not reach, and works without a surf forecast', function (): void {
    Beach::factory()->linked()->create(['town_id' => $this->town->id]);
    $periods = periodsFor('2027-01-08', 68, 'Partly Sunny');
    ConditionsReading::factory()->create([
        'kind' => ConditionsKind::Weather,
        'station' => 'MOB/111,57',
        'payload' => (new WeatherReading(60, 'Clear', 5, 'N', now()->toImmutable(), $periods[0], 'KDTS', $periods))->toArray(),
    ]);

    $days = app(WeekendOutlook::class)->forArea($this->area, $this->week);

    expect($days)->toHaveCount(1)->and($days[0]->label)->toBe('Friday')->and($days[0]->rip)->toBeNull();
});

it('reads an older weather reading without periods as no outlook', function (): void {
    Beach::factory()->linked()->create(['town_id' => $this->town->id]);
    ConditionsReading::factory()->weather('MOB/111,57')->create();

    expect(app(WeekendOutlook::class)->forArea($this->area, $this->week))->toBe([]);
});
