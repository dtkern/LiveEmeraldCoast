<?php

declare(strict_types=1);

use App\Enums\ImportSource;
use App\Jobs\RunImportJob;

it('gives import jobs room to finish before the queue retries them', fn () => expect((int) config('queue.connections.database.retry_after'))
    ->toBeGreaterThan((new RunImportJob(ImportSource::Ticketmaster))->timeout));

it('lets the worker outlast an import job', function (): void {
    preg_match('/queue:work[^\n]*--timeout=(\d+)/', (string) file_get_contents(base_path('compose.yml')), $match);
    expect((int) ($match[1] ?? 0))->toBeGreaterThan((new RunImportJob(ImportSource::Ticketmaster))->timeout)
        ->toBeLessThan((int) config('queue.connections.database.retry_after'));
});
