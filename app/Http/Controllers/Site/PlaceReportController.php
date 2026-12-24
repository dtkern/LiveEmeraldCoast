<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\PlaceReport\ReportPlaceAction;
use App\Enums\PlaceReportReason;
use App\Repositories\PlaceRepository;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\VisitorKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Report a problem" on a place page. Every accepted post gets the same
 * thanks and never a count; a bot that fills the hidden `website` field is
 * thanked and nothing is stored. The visitor is kept only as a keyed hash
 * of their IP. Back to the place, or to its list when the report hid it.
 */
final readonly class PlaceReportController
{
    public const string THANKS = "Thanks! We'll take a look.";

    /** The flash that tells the place page the notice is about a report. */
    public const string REPORTED = 'place_reported';

    public function __construct(
        private PlaceRepository $places,
        private ReportPlaceAction $report,
    ) {}

    public function __invoke(Request $request, string $slug): RedirectResponse
    {
        $place = $this->places->findListedBySlug($slug);

        abort_if($place === null, 404);

        $back = redirect()->to(route('places.show', $place->slug).'#report');

        if (filled($request->input('website'))) {
            return $back->with('status', self::THANKS)->with(self::REPORTED, true);
        }

        $validated = $request->validate([
            'reason' => ['required', Rule::enum(PlaceReportReason::class)],
            'note' => ['nullable', 'string', 'max:'.ReportPlaceAction::NOTE_MAX],
        ]);

        $this->report->execute(
            $place,
            PlaceReportReason::from((string) $validated['reason']),
            isset($validated['note']) ? (string) $validated['note'] : null,
            hash_hmac('sha256', VisitorKey::of($request->ip()), (string) config('app.key')),
        );

        if ($place->refresh()->hidden_by_reports_at !== null) {
            return redirect()->to(SeoMetaBuilder::placesPath($place->category))->with('status', self::THANKS)->with(self::REPORTED, true);
        }

        return $back->with('status', self::THANKS)->with(self::REPORTED, true);
    }
}
