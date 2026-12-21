<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\Conditions\UvForecast;
use App\Enums\ConditionsKind;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Enums\UvLevel;
use App\Models\Beach;
use App\Repositories\ConditionsReadingRepository;
use Illuminate\Support\Facades\Http;

it('stores the UV index for the coast\'s date', function (): void {
    Beach::factory()->create(['uv_zip' => '32541']);
    Http::fake(['data.epa.gov/*/ZIP/32541/JSON' => Http::response(fixtureBody('epa/uv-daily-32541.json'))]);

    app(RunImportAction::class)->execute(ImportSource::EpaUv);
    $uv = UvForecast::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Uv, '32541')->payload);

    expect($uv->index)->toBe(3)->and($uv->date->toDateString())->toBe('2026-12-21')->and(UvLevel::fromIndex(3))->toBe(UvLevel::Moderate);
});

it('fails the UV run when the only ZIP is unknown', function (): void {
    Beach::factory()->create(['uv_zip' => '00000']);
    Http::fake(['data.epa.gov/*' => Http::response(fixtureBody('epa/uv-unknown-zip.json'), 404)]);

    $run = app(RunImportAction::class)->execute(ImportSource::EpaUv);

    expect($run->status)->toBe(ImportRunStatus::Failed)->and($run->error)->toContain('could not be located');
});

it('fails on an empty answer', function (): void {
    Beach::factory()->create(['uv_zip' => '32541']);
    Http::fake(['data.epa.gov/*' => Http::response([])]);

    expect(app(RunImportAction::class)->execute(ImportSource::EpaUv)->error)->toContain('no UV forecast');
});

it('grades the index on the EPA scale', function (int $index, UvLevel $level, string $label, string $tone): void {
    expect(UvLevel::fromIndex($index))->toBe($level)->and($level->label())->toBe($label)->and($level->tone())->toBe($tone);
})->with([
    [0, UvLevel::Low, 'Low', 'good'],
    [2, UvLevel::Low, 'Low', 'good'],
    [5, UvLevel::Moderate, 'Moderate', 'neutral'],
    [7, UvLevel::High, 'High', 'caution'],
    [10, UvLevel::VeryHigh, 'Very high', 'danger'],
    [11, UvLevel::Extreme, 'Extreme', 'danger'],
]);
