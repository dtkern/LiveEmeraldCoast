<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PlaceReportReason;
use App\Enums\PlaceReportStatus;
use App\Models\Place;
use App\Models\PlaceReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads and writes of visitors' reports on places.
 */
final class PlaceReportRepository
{
    public function findOpen(Place $place, PlaceReportReason $reason, string $reporterHash): ?PlaceReport
    {
        return PlaceReport::query()
            ->where('place_id', $place->id)
            ->where('reason', $reason)
            ->where('reporter_hash', $reporterHash)
            ->where('status', PlaceReportStatus::Open)
            ->first();
    }

    /**
     * The place's open reports, newest first, for the owner to read.
     *
     * @return Collection<int, PlaceReport>
     */
    public function openFor(Place $place): Collection
    {
        return PlaceReport::query()
            ->where('place_id', $place->id)
            ->where('status', PlaceReportStatus::Open)
            ->latest()
            ->latest('id')
            ->get();
    }

    /** How many different visitors have an open report of this reason on the place. */
    public function openReporterCount(Place $place, PlaceReportReason $reason): int
    {
        return PlaceReport::query()
            ->where('place_id', $place->id)
            ->where('reason', $reason)
            ->where('status', PlaceReportStatus::Open)
            ->whereNotIn('reporter_hash', PlaceReport::query()
                ->select('reporter_hash')
                ->where('place_id', $place->id)
                ->where('status', PlaceReportStatus::Dismissed))
            ->distinct()
            ->count('reporter_hash');
    }

    /**
     * Open reports per reason on the place, in the reasons' order.
     *
     * @return array<string, int> reason value => count
     */
    public function openReasonCounts(Place $place): array
    {
        $counts = PlaceReport::query()
            ->where('place_id', $place->id)
            ->where('status', PlaceReportStatus::Open)
            ->selectRaw('reason, count(*) as aggregate')
            ->groupBy('reason')
            ->pluck('aggregate', 'reason')
            ->all();
        $ordered = [];

        foreach (PlaceReportReason::cases() as $reason) {
            if (isset($counts[$reason->value])) {
                $ordered[$reason->value] = (int) $counts[$reason->value];
            }
        }

        return $ordered;
    }

    /**
     * Places with open reports, with the time of the latest one as `last_reported_at`.
     *
     * @return Builder<Place>
     */
    public function reportedPlacesQuery(): Builder
    {
        return Place::query()
            ->whereHas('reports', fn (Builder $query) => $query->where('status', PlaceReportStatus::Open))
            ->withMax(['reports as last_reported_at' => fn (Builder $query) => $query->where('status', PlaceReportStatus::Open)], 'created_at');
    }

    public function reportedPlaceCount(): int
    {
        return $this->reportedPlacesQuery()->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PlaceReport
    {
        return PlaceReport::query()->create($attributes);
    }

    /** Closes every open report on the place with the status. */
    public function resolveOpen(Place $place, PlaceReportStatus $status): void
    {
        PlaceReport::query()
            ->where('place_id', $place->id)
            ->where('status', PlaceReportStatus::Open)
            ->update(['status' => $status, 'resolved_at' => now()]);
    }

    public function deleteForPlace(Place $place): void
    {
        PlaceReport::query()->where('place_id', $place->id)->delete();
    }
}
