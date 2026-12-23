<?php

declare(strict_types=1);

namespace App\Actions\PlaceReport;

use App\Enums\PlaceReportReason;
use App\Enums\PlaceReportStatus;
use App\Events\SiteContentChanged;
use App\Models\Place;
use App\Models\PlaceReport;
use App\Repositories\PlaceReportRepository;
use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * A visitor reports a problem with a place. A visitor (by the hash of
 * their IP) has one open report per reason on a place: reporting again
 * returns it. HIDE_AFTER different visitors saying it closed hide the
 * place until the owner looks.
 */
final readonly class ReportPlaceAction
{
    public const int HIDE_AFTER = 3;

    public const int NOTE_MAX = 500;

    public function __construct(
        private PlaceReportRepository $reports,
        private PlaceRepository $places,
    ) {}

    public function execute(Place $place, PlaceReportReason $reason, ?string $note, string $reporterHash): PlaceReport
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:'.self::NOTE_MAX]])->validate();

        $existing = $this->reports->findOpen($place, $reason, $reporterHash);

        if ($existing !== null) {
            return $existing;
        }

        [$report, $hidden] = DB::transaction(function () use ($place, $reason, $note, $reporterHash): array {
            $report = $this->reports->create([
                'place_id' => $place->id,
                'reason' => $reason,
                'note' => $note,
                'status' => PlaceReportStatus::Open,
                'reporter_hash' => $reporterHash,
            ]);
            $hide = $reason === PlaceReportReason::Closed
                && $place->hidden_by_reports_at === null
                && $this->reports->openReporterCount($place, $reason) >= self::HIDE_AFTER;

            if ($hide) {
                $this->places->update($place, ['hidden_by_reports_at' => now()]);
            }

            return [$report, $hide];
        });

        if ($hidden) {
            SiteContentChanged::dispatch();
        }

        return $report;
    }
}
