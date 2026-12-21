<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\ImportRun;
use Carbon\CarbonInterface;

/**
 * Reads and writes of import runs.
 */
final class ImportRunRepository
{
    public function start(ImportSource $source): ImportRun
    {
        return ImportRun::query()->create([
            'source' => $source,
            'status' => ImportRunStatus::Running,
            'started_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function finish(ImportRun $run, array $attributes): ImportRun
    {
        $run->fill($attributes + ['finished_at' => now()])->save();

        return $run;
    }

    public function latest(ImportSource $source): ?ImportRun
    {
        return ImportRun::query()->where('source', $source)->latest('started_at')->latest('id')->first();
    }

    public function latestSuccess(ImportSource $source): ?ImportRun
    {
        return ImportRun::query()
            ->where('source', $source)
            ->where('status', ImportRunStatus::Succeeded)
            ->latest('started_at')
            ->latest('id')
            ->first();
    }

    public function deleteOlderThan(ImportSource $source, CarbonInterface $before): void
    {
        ImportRun::query()->where('source', $source)->where('started_at', '<', $before)->delete();
    }
}
