<?php

declare(strict_types=1);

use App\Actions\Beach\LinkBeachWaterQualitySiteAction;
use App\Actions\Beach\SaveBeachAction;
use App\Actions\ImportRun\RunImportAction;
use App\Enums\County;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Models\WaterQualitySite;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

it('stores sampling sites with the coordinates from their link and links beaches', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    Http::fake(['services1.arcgis.com/*' => Http::response(fixtureBody('fdoh/sampling-points.json'))]);

    $run = app(RunImportAction::class)->execute(ImportSource::FdohSites);
    $site = WaterQualitySite::where('station_id', 'Bay12')->first();

    expect($run->created)->toBe(3)
        ->and($site)->name->toBe('8th Street')->latitude->toEqual('29.9368917')->county->toBe(County::Bay)->is_active->toBeTrue()
        ->results_url->toStartWith('https://www.floridahealth.gov/')
        ->and(Beach::where('slug', 'mexico-beach')->first()->water_quality_site_id)->toBe($site->id);
});

it('takes the attribute coordinates when the link has none', function (): void {
    $body = json_decode(fixtureBody('fdoh/sampling-points.json'), true);
    $body['features'][0]['attributes']['Link'] = 'https://www.floridahealth.gov/beach-detail/?County=Bay&SPLocation=8TH+STREET';
    Http::fake(['services1.arcgis.com/*' => Http::response($body)]);

    app(RunImportAction::class)->execute(ImportSource::FdohSites);

    expect(WaterQualitySite::where('station_id', 'Bay12')->value('longitude'))->toEqual('-85.4033414');
});

it('skips a site whose results link is not a web address', function (): void {
    $body = json_decode(fixtureBody('fdoh/sampling-points.json'), true);
    $body['features'][0]['attributes']['Link'] = 'javascript:alert(1)//?SPLat=29.9368917&SPLong=-85.4033414';
    Http::fake(['services1.arcgis.com/*' => Http::response($body)]);

    app(RunImportAction::class)->execute(ImportSource::FdohSites);

    expect(WaterQualitySite::where('station_id', 'Bay12')->exists())->toBeFalse()
        ->and(WaterQualitySite::count())->toBe(2);
});

it('moves a beach off an inactive site and keeps the owner\'s pick', function (): void {
    $inactive = WaterQualitySite::factory()->create(['is_active' => false, 'latitude' => 30.39, 'longitude' => -86.50]);
    $picked = WaterQualitySite::factory()->create(['latitude' => 30.30, 'longitude' => -87.40]);
    $near = WaterQualitySite::factory()->create(['station_id' => 'Oka1', 'latitude' => 30.391, 'longitude' => -86.501]);
    WaterQualitySite::factory()->create(['latitude' => 30.3901, 'longitude' => -86.5001, 'missing_since' => now()]);
    $moved = Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50, 'water_quality_site_id' => $inactive->id]);
    $kept = app(SaveBeachAction::class)->execute(Beach::factory()->create(['latitude' => 30.39, 'longitude' => -86.50]), ['water_quality_site_id' => $picked->id]);
    $far = Beach::factory()->create(['latitude' => 29.5, 'longitude' => -85.0]);
    $link = app(LinkBeachWaterQualitySiteAction::class);

    expect($link->execute($moved)->fresh()->water_quality_site_id)->toBe($near->id)
        ->and($link->execute($kept)->fresh()->water_quality_site_id)->toBe($picked->id)
        ->and($link->execute($far)->fresh()->water_quality_site_id)->toBeNull();
});

it('marks a site the source no longer returns and refuses an answer with almost nothing', function (): void {
    WaterQualitySite::factory()->create(['station_id' => 'Gone1']);
    Http::fake(['services1.arcgis.com/*' => Http::sequence()->push(fixtureBody('fdoh/sampling-points.json'))->push(['features' => []])]);

    $run = app(RunImportAction::class)->execute(ImportSource::FdohSites);
    expect($run->hidden)->toBe(1)->and(WaterQualitySite::where('station_id', 'Gone1')->value('missing_since'))->not->toBeNull();

    WaterQualitySite::factory()->count(10)->sequence(fn (Sequence $s): array => ['station_id' => 'S'.$s->index])->create();
    $run = app(RunImportAction::class)->execute(ImportSource::FdohSites);

    expect($run->status)->toBe(ImportRunStatus::Failed)->and($run->error)->toContain('fewer than half of the 13 on file');
});

it('refuses a site that does not exist', function (): void {
    app(SaveBeachAction::class)->execute(Beach::factory()->create(), ['water_quality_site_id' => 999999]);
})->throws(ValidationException::class);
