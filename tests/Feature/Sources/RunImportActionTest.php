<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Data\ImportResult;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Models\ImportRun;
use Illuminate\Support\Facades\Cache;

it('records a successful run with its counts', function (): void {
    fakeImporter(ImportSource::FdepAccess, new ImportResult(created: 3, updated: 2, warnings: ['1 point without coordinates']));

    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);

    expect($run->status)->toBe(ImportRunStatus::Succeeded)
        ->and($run->created)->toBe(3)
        ->and($run->updated)->toBe(2)
        ->and($run->warnings)->toBe(['1 point without coordinates'])
        ->and($run->finished_at)->not->toBeNull();
});

it('records a failed run with the error', function (): void {
    fakeImporter(ImportSource::NwsAlerts, new SourceException('Weather alerts (NWS): HTTP 503'));

    $run = app(RunImportAction::class)->execute(ImportSource::NwsAlerts);

    expect($run->status)->toBe(ImportRunStatus::Failed)
        ->and($run->error)->toBe('SourceException: Weather alerts (NWS): HTTP 503')
        ->and($run->finished_at)->not->toBeNull();
});

it('skips a source that is already running', function (): void {
    fakeImporter(ImportSource::NwsAlerts, new ImportResult);
    Cache::lock('import:nws_alerts', 900)->get();

    expect(app(RunImportAction::class)->execute(ImportSource::NwsAlerts))->toBeNull()
        ->and(ImportRun::count())->toBe(0);
});

it('skips a disabled source', function (): void {
    fakeImporter(ImportSource::EpaUv, new ImportResult);
    config()->set('lec.sources.epa_uv.enabled', false);

    expect(app(RunImportAction::class)->execute(ImportSource::EpaUv))->toBeNull();
});

it('forgets runs older than 30 days of the same source', function (): void {
    fakeImporter(ImportSource::EpaUv, new ImportResult);
    $old = ImportRun::factory()->succeeded()->create(['source' => ImportSource::EpaUv, 'started_at' => now()->subDays(31)]);
    $otherSource = ImportRun::factory()->succeeded()->create(['source' => ImportSource::NwsAlerts, 'started_at' => now()->subDays(31)]);

    app(RunImportAction::class)->execute(ImportSource::EpaUv);

    expect(ImportRun::find($old->id))->toBeNull()->and(ImportRun::find($otherSource->id))->not->toBeNull();
});

it('names the source in its exceptions', function (): void {
    expect(SourceException::badResponse(ImportSource::NoaaTides, 'HTTP 500')->getMessage())->toBe('Tides (NOAA): HTTP 500');
});
