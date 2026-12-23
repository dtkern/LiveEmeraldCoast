<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Enums\PlaceCategory;
use App\Repositories\PlaceRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The Eat and Stay lists and every listed place, unless the owner hid it
 * from search or pointed its canonical address elsewhere.
 */
final readonly class PlaceSitemapSource implements SitemapSource
{
    public function __construct(private PlaceRepository $places) {}

    public function entries(): iterable
    {
        $places = $this->places->listedForSitemap();
        $latest = $places->max('updated_at');

        foreach ([PlaceCategory::Eat, PlaceCategory::Stay] as $category) {
            yield new SitemapEntry(SeoMetaBuilder::canonicalFor(SeoMetaBuilder::placesPath($category)), $latest);
        }

        foreach ($places as $place) {
            $path = '/places/'.$place->slug;

            if (SitemapRules::isListed($place, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), $place->updated_at);
            }
        }
    }
}
