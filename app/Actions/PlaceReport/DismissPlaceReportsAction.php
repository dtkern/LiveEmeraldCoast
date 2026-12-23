<?php

declare(strict_types=1);

namespace App\Actions\PlaceReport;

use App\Enums\PlaceReportStatus;
use App\Events\SiteContentChanged;
use App\Models\Place;
use App\Repositories\PlaceReportRepository;
use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;

/**
 * The owner keeps a reported place showing: its open reports are
 * dismissed and a hiding by reports is lifted.
 */
final readonly class DismissPlaceReportsAction
{
    public function __construct(
        private PlaceReportRepository $reports,
        private PlaceRepository $places,
    ) {}

    public function execute(Place $place): Place
    {
        DB::transaction(function () use ($place): void {
            $this->reports->resolveOpen($place, PlaceReportStatus::Dismissed);
            $this->places->update($place, ['hidden_by_reports_at' => null]);
        });

        SiteContentChanged::dispatch();

        return $place;
    }
}
