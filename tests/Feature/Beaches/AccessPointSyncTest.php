<?php

declare(strict_types=1);

use App\Actions\ImportRun\RunImportAction;
use App\Enums\AccessPointSource;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Events\SiteContentChanged;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('assigns every public Gulf access of the coast to a named beach and folds the Walton duplicates', function (): void {
    Http::fake([
        'ca.dep.state.fl.us/*' => Http::response(fixtureBody('fdep/beach-access-full.json')),
        'services1.arcgis.com/*' => Http::response(fixtureBody('walton/beach-access-full.json')),
    ]);

    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    app(RunImportAction::class)->execute(ImportSource::WaltonAccess);
    $public = BeachAccessPoint::query()->where('is_visible', true)->whereNull('missing_since')->whereNull('duplicate_of_id');

    expect(BeachAccessPoint::whereNotNull('duplicate_of_id')->count())->toBe(56)
        ->and((clone $public)->count())->toBe(323)
        ->and((clone $public)->whereNull('beach_id')->pluck('name')->all())->toBe([])
        ->and(Beach::where('slug', 'deer-lake-state-park')->first()->accessPoints()->count())->toBe(1)
        ->and(Beach::where('slug', 'alys-beach')->first()->accessPoints()->count())->toBe(0);
});

it('runs twice to the same state', function (): void {
    Http::fake([
        'ca.dep.state.fl.us/*' => Http::response(fixtureBody('fdep/beach-access.json')),
    ]);
    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    Event::fake([SiteContentChanged::class]);

    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);

    expect($run)->created->toBe(0)->updated->toBe(0)->hidden->toBe(0)->unchanged->toBe(8)
        ->and(BeachAccessPoint::count())->toBe(8);
    Event::assertNotDispatched(SiteContentChanged::class);
});

it('brings back a point the source returns again', function (): void {
    $without = fixtureWithout('fdep/beach-access.json', 'STATE_ID', '31BA066000');
    Http::fake(['ca.dep.state.fl.us/*' => Http::sequence()->push(fixtureBody('fdep/beach-access.json'))->push($without)->push(fixtureBody('fdep/beach-access.json'))]);

    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);

    expect(BeachAccessPoint::where('external_id', '31BA066000')->value('missing_since'))->toBeNull()
        ->and($run->updated)->toBe(1);
});

it('refuses to hide most of a source when it answers with almost nothing', function (): void {
    BeachAccessPoint::factory()->count(12)->sequence(fn (Sequence $s): array => ['source' => AccessPointSource::Fdep, 'external_id' => 'X'.$s->index])->create();
    Http::fake(['ca.dep.state.fl.us/*' => Http::response(['features' => []])]);

    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);

    expect($run->status)->toBe(ImportRunStatus::Failed)->and($run->error)->toContain('fewer than half of the 12 on file')
        ->and(BeachAccessPoint::whereNotNull('missing_since')->count())->toBe(0);
});
