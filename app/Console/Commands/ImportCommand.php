<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\ImportRun\RunImportAction;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Services\Sources\SourceHealth;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * `lec:import {source}`: runs a source now, in the foreground. `--all` runs
 * every enabled source; no argument lists the sources and their last success.
 */
#[Signature('lec:import {source? : The source key} {--all : Run every enabled source}')]
#[Description('Import from an outside source (beach accesses, weather, tides, …)')]
final class ImportCommand extends Command
{
    public function handle(RunImportAction $action, SourceHealth $health): int
    {
        $key = $this->argument('source');

        if ($this->option('all')) {
            $ok = true;

            foreach (ImportSource::cases() as $source) {
                $ok = $this->runOne($action, $source) && $ok;
            }

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        if (! is_string($key) || $key === '') {
            $this->table(['Source', 'Name', 'Last success', 'Problem'], array_map(fn ($status): array => [
                $status->source->value,
                $status->source->label(),
                $status->lastSuccessAt?->timezone((string) config('lec.display_timezone'))->format('M j, g:i a') ?? 'never',
                $status->problem ?? '',
            ], $health->all()));

            return self::SUCCESS;
        }

        $source = ImportSource::tryFrom($key);

        if ($source === null) {
            $this->error('Unknown source. Use one of: '.implode(', ', array_column(ImportSource::cases(), 'value')));

            return self::FAILURE;
        }

        return $this->runOne($action, $source) ? self::SUCCESS : self::FAILURE;
    }

    private function runOne(RunImportAction $action, ImportSource $source): bool
    {
        $run = $action->execute($source);

        if ($run === null) {
            $this->warn("{$source->label()}: skipped (turned off, or already running).");

            return true;
        }

        if ($run->status === ImportRunStatus::Failed) {
            $this->error("{$source->label()}: {$run->error}");

            return false;
        }

        $this->info("{$source->label()}: {$run->created} new, {$run->updated} updated, {$run->hidden} hidden, {$run->unchanged} unchanged");

        foreach ($run->warnings ?? [] as $warning) {
            $this->warn("  {$warning}");
        }

        return true;
    }
}
