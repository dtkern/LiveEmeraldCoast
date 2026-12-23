<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Repositories\ActivityRepository;
use App\Services\Pictures\PictureResolver;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\SafeLink;
use Illuminate\Contracts\View\View;

/**
 * An activity page: the partner's preview and its "Book" button. An
 * activity that is not listed (hidden, dropped by the partner, in a hidden
 * town, or from a partner that is switched off) is a 404.
 */
final readonly class ActivityPageController
{
    public const int MORE_LIMIT = 4;

    public function __construct(
        private ActivityRepository $activities,
        private SeoMetaBuilder $seo,
        private PictureResolver $pictures,
    ) {}

    public function __invoke(string $slug): View
    {
        $activity = $this->activities->findListedBySlug($slug);

        abort_if($activity === null, 404);

        $activity->load('town');
        $summary = trim((string) $activity->summary);

        return view('site.activities.show', [
            'activity' => $activity,
            'picture' => $this->pictures->for($activity),
            'bookingUrl' => SafeLink::web($activity->booking_url),
            'paragraphs' => $summary === '' ? [] : preg_split('/\R[ \t]*\R\s*/u', $summary),
            'more' => $this->activities->moreInTown($activity, self::MORE_LIMIT),
            'seo' => $this->seo->forActivity($activity),
        ]);
    }
}
