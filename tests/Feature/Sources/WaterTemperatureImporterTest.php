<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\Conditions\WaterTemperature;
use App\Enums\ConditionsKind;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Repositories\ConditionsReadingRepository;
use Illuminate\Support\Facades\Http;

it('stores the latest water temperature and keeps it when a station has none', function (): void {
    Beach::factory()->create(['water_temp_station' => '8729210']);
    Beach::factory()->create(['water_temp_station' => '8729840']);
    ConditionsReading::factory()->waterTemp('8729840', 61.2)->create();
    Http::fake([
        'api.tidesandcurrents.noaa.gov/*station=8729210*' => Http::response(fixtureBody('noaa/water-temperature-latest-8729210.json')),
        'api.tidesandcurrents.noaa.gov/*station=8729840*' => Http::response(fixtureBody('noaa/water-temperature-no-data.json')),
    ]);

    $run = app(RunImportAction::class)->execute(ImportSource::NoaaWaterTemp);
    $readings = app(ConditionsReadingRepository::class);
    $panamaCity = WaterTemperature::fromArray($readings->find(ConditionsKind::WaterTemp, '8729210')->payload);

    expect($run->status)->toBe(ImportRunStatus::Succeeded)
        ->and($run->warnings[0])->toBe('No water temperature from 8729840: No data was found. This product may not be offered at this station at the requested time.')
        ->and($panamaCity)->fahrenheit->toBe(59.9)->stationName->toBe('Panama City Beach pier')
        ->and($panamaCity->observedAt->toIso8601String())->toBe('2026-12-21T15:54:00+00:00')
        ->and(WaterTemperature::fromArray($readings->find(ConditionsKind::WaterTemp, '8729840')->payload)->fahrenheit)->toBe(61.2);
});
