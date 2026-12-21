<?php

declare(strict_types=1);

namespace App\Services\Sources;

use App\Data\SourceStatus;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Repositories\ImportRunRepository;

/**
 * Whether each source is working (spec 6.2: "The dashboard shows each
 * source's last successful run and errors, so a broken feed is visible").
 */
final readonly class SourceHealth
{
    public function __construct(private ImportRunRepository $runs) {}

    /**
     * @return list<SourceStatus>
     */
    public function all(): array
    {
        return array_map($this->of(...), ImportSource::cases());
    }

    /**
     * A source that is turned off (Ticketmaster without a key) is never
     * stale: it is "Not connected.".
     */
    public function of(ImportSource $source): SourceStatus
    {
        $lastRun = $this->runs->latest($source);
        $lastSuccess = $this->runs->latestSuccess($source);
        $lastSuccessAt = $lastSuccess->finished_at ?? $lastSuccess?->started_at;

        if (! $source->isEnabled()) {
            return new SourceStatus($source, $lastRun, $lastSuccessAt, false, 'Not connected.');
        }
        $isStale = $lastSuccessAt === null || $lastSuccessAt->lt(now()->subMinutes($source->staleAfterMinutes()));

        $problem = match (true) {
            $lastRun?->status === ImportRunStatus::Failed => $lastRun->error,
            $lastSuccessAt === null => 'Never ran successfully.',
            $isStale => 'No successful run in '.(int) round($lastSuccessAt->diffInMinutes(now()) / 60).' hours.',
            default => null,
        };

        return new SourceStatus($source, $lastRun, $lastSuccessAt, $isStale, $problem);
    }

    public function staleCount(): int
    {
        return count(array_filter($this->all(), fn (SourceStatus $status): bool => $status->isStale));
    }
}
