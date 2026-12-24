<?php

declare(strict_types=1);

use App\Data\Conditions\TideEvent;
use App\Data\PageContext;
use App\Enums\RedTideLevel;
use App\Enums\RipCurrentRisk;
use App\Models\Beach;
use App\Models\ConditionsReading;
use App\Models\RedTideSample;
use App\Models\Town;
use App\Models\WaterQualitySite;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:00', 'UTC'));   // noon in Chicago
    $this->beach = Beach::factory()->linked(zone: 'FLZ206', grid: 'MOB/111,57', tide: '8729547', water: '8729210', uv: '32541')->create(['county' => 'okaloosa', 'name' => 'Henderson Beach', 'latitude' => 30.3838, 'longitude' => -86.4519]);
});

it('always tells visitors to check the posted flag', function (): void {
    $html = renderLiveSection('beach_conditions', 'panel', ['beach_id' => $this->beach->id]);

    expect($html)->toContain('Conditions are not available right now.')->toContain('Check the posted flag at the beach.')
        ->toContain('Text BEACH to 44144')->toContain('href="https://myokaloosa.gov/node/214"');
});

it('shows every reading of the beach with its sources', function (): void {
    ConditionsReading::factory()->alerts('FLZ206', [alertSample('Rip Current Statement', onset: now()->subHour(), ends: now()->addDay())])->create();
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Moderate, RipCurrentRisk::High])->create();
    ConditionsReading::factory()->weather('MOB/111,57', temperatureF: 54, observedAt: now()->subHour())->create();
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now())->create();
    ConditionsReading::factory()->tides('8729547', [new TideEvent(CarbonImmutable::parse('2026-12-21 19:14', 'UTC'), 1.692, true)])->create();
    ConditionsReading::factory()->uv('32541', 3, '2026-12-21')->create();
    RedTideSample::factory()->create(['level' => RedTideLevel::VeryLow, 'sampled_on' => '2026-12-17', 'location' => 'Sand Island', 'latitude' => $this->beach->latitude, 'longitude' => $this->beach->longitude]);
    $site = WaterQualitySite::factory()->create(['name' => 'Henderson Park', 'results_url' => 'https://www.floridahealth.gov/beach-detail/?x=1']);
    $this->beach->update(['water_quality_site_id' => $site->id]);

    $html = renderLiveSection('beach_conditions', 'panel', ['beach_id' => $this->beach->id]);

    expect($html)->toContain('Conditions at Henderson Beach')->toContain('Updated 12:00 PM')
        ->toContain('Rip Current Statement')->toContain('Rip Current Statement in effect')
        ->toContain('Today')->toContain('Tomorrow')->toContain('Moderate')->toContain('High')->toContain('Around 1 foot.')
        ->toContain('Water 60° at Panama City Beach pier')->toContain('in the upper 50s')
        ->toContain('54°')->toContain('Partly Cloudy')->toContain('8 mph SE')
        ->toContain('High 1.7 ft · 1:14 PM')
        ->toContain('UV 3 Moderate')
        ->toContain('Red tide: Very low (FWC sample Dec 17, Sand Island)')
        ->toContain('Water quality is sampled at Henderson Park by the Florida Department of Health')
        ->toContain('href="https://www.floridahealth.gov/beach-detail/?x=1"')->toContain('rel="noopener"')
        ->toContain('National Weather Service')->toContain('NOAA Tides &amp; Currents')->toContain('US EPA')->toContain('FWC Fish and Wildlife Research Institute')
        ->not->toContain('Conditions are not available right now.');
});

it('credits only the sources it shows', function (): void {
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now())->create();

    expect(renderLiveSection('beach_conditions', 'panel', ['beach_id' => $this->beach->id]))
        ->toContain('NOAA Tides &amp; Currents')->not->toContain('National Weather Service')->not->toContain('US EPA');
});

it('takes the page\'s beach, else the beach nearest the page\'s town', function (): void {
    $town = Town::factory()->create(['latitude' => 30.30, 'longitude' => -87.40]);
    Beach::factory()->create(['name' => 'Perdido Test Beach', 'latitude' => 30.29, 'longitude' => -87.45]);
    Beach::factory()->hidden()->create(['name' => 'Hidden Beach', 'latitude' => 30.30, 'longitude' => -87.40]);

    expect(renderLiveSection('beach_conditions', 'panel', [], new PageContext(null, null, beach: $this->beach)))->toContain('Conditions at Henderson Beach')
        ->and(renderLiveSection('beach_conditions', 'panel', [], new PageContext($town, null)))->toContain('Conditions at Perdido Test Beach');
});

it('shows one row of readings in the compact variant', function (): void {
    ConditionsReading::factory()->surfZone('FLZ206', '2026-12-21', [RipCurrentRisk::Low])->create();

    expect(renderLiveSection('beach_conditions', 'compact', ['beach_id' => $this->beach->id]))
        ->toContain('Conditions at Henderson Beach')->toContain('Rip current: Low')->toContain('Check the posted flag at the beach.');
});

it('puts the beach in the context of its page', function (): void {
    $context = PageContext::forRequest($this->beach->load('town.areas'));

    expect($context->beach->id)->toBe($this->beach->id)
        ->and($context->town->id)->toBe($this->beach->town_id)
        ->and($context->sponsoredBy('Acme')->beach->id)->toBe($this->beach->id);
});

it('leaves out the water quality link when the results address is empty', function (): void {
    $site = WaterQualitySite::factory()->create(['name' => 'Henderson Park', 'results_url' => '']);
    $this->beach->update(['water_quality_site_id' => $site->id]);

    $html = renderLiveSection('beach_conditions', 'panel', ['beach_id' => $this->beach->id]);

    expect($html)->toContain('Water quality is sampled at Henderson Park by the Florida Department of Health.')
        ->not->toContain('see the latest results');
});
