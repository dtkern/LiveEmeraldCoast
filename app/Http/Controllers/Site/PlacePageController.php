<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Repositories\PlaceRepository;
use App\Services\Affiliates\AffiliateLinks;
use App\Services\Pictures\PictureResolver;
use App\Services\Seo\SeoMetaBuilder;
use App\Services\Sources\Google\GooglePlacesClient;
use App\Support\SafeLink;
use Illuminate\Contracts\View\View;

/**
 * A place page. A place that is not listed (hidden, missing from
 * OpenStreetMap, hidden by reports, or in a hidden town) is a 404.
 */
final readonly class PlacePageController
{
    public function __construct(
        private PlaceRepository $places,
        private SeoMetaBuilder $seo,
        private AffiliateLinks $affiliateLinks,
        private PictureResolver $pictures,
        private GooglePlacesClient $google,
    ) {}

    public function __invoke(string $slug): View
    {
        $place = $this->places->findListedBySlug($slug);

        abort_if($place === null, 404);

        $place->load(['town', 'mainPhoto']);
        $description = trim((string) $place->description);
        $phone = trim((string) $place->phone);

        return view('site.places.show', [
            'place' => $place,
            'website' => SafeLink::web($place->website),
            'phoneHref' => $phone === '' ? null : 'tel:'.preg_replace('/[^\d+]/', '', $phone),
            'directions' => 'https://www.google.com/maps/dir/?api=1&destination='.(float) $place->latitude.','.(float) $place->longitude,
            'paragraphs' => $description === '' ? [] : preg_split('/\R[ \t]*\R\s*/u', $description),
            'picture' => $this->pictures->for($place),
            'google' => $this->google->forPlace($place),
            'bookingLinks' => $this->affiliateLinks->forStay($place),
            'seo' => $this->seo->forPlace($place),
        ]);
    }
}
