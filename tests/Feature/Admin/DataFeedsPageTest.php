<?php

declare(strict_types=1);

use App\Enums\ImportSource;
use App\Filament\Admin\Pages\DataFeeds;
use App\Jobs\RunImportJob;
use App\Models\ImportRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    $this->actingAs(User::factory()->owner()->create());
});

it('shows each feed with its last success and its problem', function (): void {
    ImportRun::factory()->succeeded()->create(['source' => ImportSource::NwsWeather, 'started_at' => now()->subHours(5), 'finished_at' => now()->subHours(5)]);
    ImportRun::factory()->failed('SourceException: HTTP 503')->create(['source' => ImportSource::NwsWeather, 'started_at' => now()->subMinutes(5)]);
    ImportRun::factory()->succeeded()->create(['source' => ImportSource::NwsAlerts, 'started_at' => now()->subMinutes(5), 'finished_at' => now()->subMinutes(5)]);

    $this->get('/admin/data-feeds')->assertOk();
    Livewire::test(DataFeeds::class)
        ->assertSee('Weather (NWS)')
        ->assertSee('SourceException: HTTP 503')
        ->assertSee('Never ran successfully.');
});

it('runs a feed now on request', function (): void {
    Queue::fake();

    Livewire::test(DataFeeds::class)->callTableAction('runNow', ImportSource::EpaUv->value);

    Queue::assertPushed(RunImportJob::class, fn (RunImportJob $job): bool => $job->source === ImportSource::EpaUv);
});

it('counts stale feeds in the menu badge', function (): void {
    ImportRun::factory()->succeeded()->create(['source' => ImportSource::NwsAlerts, 'started_at' => now()->subMinutes(5), 'finished_at' => now()->subMinutes(5)]);

    expect(DataFeeds::getNavigationBadge())->toBe((string) (count(ImportSource::cases()) - 1));
});
