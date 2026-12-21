<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ImportSource;
use App\Enums\RedTideLevel;
use App\Models\RedTideSample;
use App\Repositories\RedTideSampleRepository;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-21 16:00', 'UTC')));

it('stores red tide samples with their level and Eastern date', function (): void {
    Http::fake(['services2.arcgis.com/*' => Http::response(fixtureBody('fwc/hab-current.json'))]);

    $run = app(RunImportAction::class)->execute(ImportSource::FwcRedTide);

    expect($run->created)->toBe(3)
        ->and(RedTideSample::where('hab_id', 'HABW261218-017')->first())
        ->sampled_on->toDateString()->toBe('2026-12-17')->level->toBe(RedTideLevel::NotPresent)->location->toBe('Sand Island; NE of (Pensacola Bay)')
        ->county->toBe('Escambia');
    Http::assertSent(fn (Request $r): bool => str_contains(urldecode($r->url()), 'SAMPLE_DATE >= CURRENT_TIMESTAMP - 8')
        && str_contains(urldecode($r->url()), 'geometry=-87.6,29.8,-85.3,30.7') && str_contains($r->url(), 'esriGeometryEnvelope'));
});

it('updates a sample, skips an unknown level and forgets samples older than 30 days', function (): void {
    RedTideSample::factory()->create(['hab_id' => 'HABW261218-017', 'level' => RedTideLevel::Low]);
    $old = RedTideSample::factory()->create(['sampled_on' => '2026-11-15']);
    $body = json_decode(fixtureBody('fwc/hab-current.json'), true);
    $body['features'][] = ['attributes' => ['HAB_ID' => 'HABX', 'SAMPLE_DATE' => 1797483600000, 'LOCATION' => 'X', 'LATITUDE' => 30.3, 'LONGITUDE' => -87.0, 'Abundance' => 'present', 'County' => 'Escambia']];
    Http::fake(['services2.arcgis.com/*' => Http::response($body)]);

    $run = app(RunImportAction::class)->execute(ImportSource::FwcRedTide);

    expect($run)->created->toBe(2)->updated->toBe(1)->hidden->toBe(1)
        ->and($run->warnings)->toBe(['Skipped HABX: unknown abundance "present"'])
        ->and(RedTideSample::where('hab_id', 'HABW261218-017')->value('level'))->toBe(RedTideLevel::NotPresent)
        ->and(RedTideSample::find($old->id))->toBeNull();
});

it('finds the worst recent sample near a beach', function (): void {
    RedTideSample::factory()->create(['level' => RedTideLevel::Low, 'sampled_on' => '2026-12-15', 'latitude' => 30.33, 'longitude' => -87.14]);
    RedTideSample::factory()->create(['level' => RedTideLevel::High, 'sampled_on' => '2026-12-01', 'latitude' => 30.33, 'longitude' => -87.14]);  // too old
    RedTideSample::factory()->create(['level' => RedTideLevel::Medium, 'sampled_on' => '2026-12-16', 'latitude' => 30.39, 'longitude' => -86.50]);  // too far

    expect(app(RedTideSampleRepository::class)->worstNear(30.3318, -87.1407, 10, CarbonImmutable::parse('2026-12-13'))->level)->toBe(RedTideLevel::Low);
});

it('takes the latest of equally bad samples', function (): void {
    RedTideSample::factory()->create(['hab_id' => 'A', 'level' => RedTideLevel::Low, 'sampled_on' => '2026-12-14', 'latitude' => 30.33, 'longitude' => -87.14]);
    RedTideSample::factory()->create(['hab_id' => 'B', 'level' => RedTideLevel::Low, 'sampled_on' => '2026-12-18', 'latitude' => 30.33, 'longitude' => -87.14]);

    expect(app(RedTideSampleRepository::class)->worstNear(30.3318, -87.1407, 10, CarbonImmutable::parse('2026-12-13'))->hab_id)->toBe('B')
        ->and(app(RedTideSampleRepository::class)->worstNear(29.0, -85.0, 10, CarbonImmutable::parse('2026-12-13')))->toBeNull();
});

it('reads FWC\'s abundance texts', function (string $text, ?RedTideLevel $level): void {
    expect(RedTideLevel::fromAbundance($text))->toBe($level);
})->with([
    ['not present/background (0-1,000)', RedTideLevel::NotPresent],
    ['very low (>1,000-10,000)', RedTideLevel::VeryLow],
    ['low (>10,000-100,000)', RedTideLevel::Low],
    ['medium (>100,000-1,000,000)', RedTideLevel::Medium],
    ['high (>1,000,000)', RedTideLevel::High],
    ['present', null],
]);

it('labels, tones and ranks the levels', function (): void {
    expect(RedTideLevel::VeryLow)->label()->toBe('Very low')->tone()->toBe('caution')
        ->and(RedTideLevel::NotPresent->tone())->toBe('good')
        ->and(RedTideLevel::Medium->tone())->toBe('danger')
        ->and(RedTideLevel::High->rank())->toBeGreaterThan(RedTideLevel::Medium->rank());
});
