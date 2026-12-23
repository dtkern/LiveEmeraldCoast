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
 * The owner agrees a place closed: its open reports are confirmed and it
 * is hidden for good, locked so the next import does not show it again.
 */
final readonly class ConfirmPlaceClosedAction
{
    public function __construct(
        private PlaceReportRepository $reports,
        private PlaceRepository $places,
    ) {}

    public function execute(Place $place): Place
    {
        DB::transaction(function () use ($place): void {
            $this->reports->resolveOpen($place, PlaceReportStatus::Confirmed);
            $this->places->update($place, [
                'is_visible' => false,
                'hidden_by_reports_at' => null,
                'locked_fields' => array_values(array_unique([...($place->locked_fields ?? []), 'is_visible'])),
            ]);
        });

        SiteContentChanged::dispatch();

        return $place;
    }
}
