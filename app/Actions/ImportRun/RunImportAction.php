<?php

declare(strict_types=1);

namespace App\Actions\ImportRun;

use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\ImportRun;
use App\Repositories\ImportRunRepository;
use App\Services\Sources\ImporterRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs one source's importer and records the run: counts and warnings when
 * it succeeds, the error when it fails. One run per source at a time; runs
 * older than 30 days are deleted.
 */
final readonly class RunImportAction
{
    private const int LOCK_SECONDS = 900;

    private const int KEEP_DAYS = 30;

    private const int MAX_ERROR_LENGTH = 2000;

    public function __construct(
        private ImporterRegistry $importers,
        private ImportRunRepository $runs,
    ) {}

    /**
     * @return ImportRun|null null when the source is turned off or already running
     */
    public function execute(ImportSource $source): ?ImportRun
    {
        if (! $source->isEnabled()) {
            return null;
        }

        $lock = Cache::lock("import:{$source->value}", self::LOCK_SECONDS);

        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->run($source);
        } finally {
            $lock->release();
            $this->runs->deleteOlderThan($source, now()->subDays(self::KEEP_DAYS));
        }
    }

    private function run(ImportSource $source): ImportRun
    {
        $run = $this->runs->start($source);

        try {
            $result = $this->importers->for($source)->import();
        } catch (Throwable $exception) {
            report($exception);

            return $this->runs->finish($run, [
                'status' => ImportRunStatus::Failed,
                'error' => Str::limit(class_basename($exception).': '.$exception->getMessage(), self::MAX_ERROR_LENGTH, ''),
            ]);
        }

        return $this->runs->finish($run, [
            'status' => ImportRunStatus::Succeeded,
            'created' => $result->created,
            'updated' => $result->updated,
            'hidden' => $result->hidden,
            'unchanged' => $result->unchanged,
            'warnings' => $result->warnings,
        ]);
    }
}
