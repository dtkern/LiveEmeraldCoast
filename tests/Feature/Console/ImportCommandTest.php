<?php

declare(strict_types=1);

use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;

it('runs a source and prints its counts', function (): void {
    fakeImporter(ImportSource::FdepAccess, new ImportResult(created: 2, updated: 1, hidden: 1, unchanged: 5, warnings: ['Skipped X: no coordinates']));

    $this->artisan('lec:import', ['source' => 'fdep_access'])
        ->expectsOutputToContain('Beach accesses (Florida DEP): 2 new, 1 updated, 1 hidden, 5 unchanged')
        ->expectsOutputToContain('Skipped X: no coordinates')
        ->assertSuccessful();
});

it('refuses an unknown source', function (): void {
    $this->artisan('lec:import', ['source' => 'nope'])
        ->expectsOutputToContain('Unknown source. Use one of: nws_weather')
        ->assertFailed();
});

it('fails when the run fails', function (): void {
    fakeImporter(ImportSource::NwsAlerts, new SourceException('Weather alerts (NWS): HTTP 503'));

    $this->artisan('lec:import', ['source' => 'nws_alerts'])
        ->expectsOutputToContain('HTTP 503')
        ->assertFailed();
});

it('lists the sources without an argument', function (): void {
    $this->artisan('lec:import')
        ->expectsOutputToContain('fwc_red_tide')
        ->assertSuccessful();
});
