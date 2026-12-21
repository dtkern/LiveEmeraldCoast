<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ImportSource;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs one source's import on the queue (scheduled, or "Run now" on the
 * Data feeds screen). A failed run is recorded, never retried here: the
 * next scheduled run is the retry.
 */
final class RunImportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly ImportSource $source) {}

    public function handle(RunImportAction $action): void
    {
        $action->execute($this->source);
    }
}
