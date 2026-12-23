<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Repositories\ActivityRepository;
use App\Repositories\PlaceRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The Things to do list and every listed activity, unless the owner hid it
 * from search or pointed its canonical address elsewhere.
 */
final readonly class ActivitySitemapSource implements SitemapSource
{
    public function __construct(
        private ActivityRepository $activities,
        private PlaceRepository $places,
    ) {}

    public function entries(): iterable
    {
        $activities = $this->activities->listedForSitemap();

        yield new SitemapEntry(
            SeoMetaBuilder::canonicalFor('/things-to-do'),
            SitemapRules::latest($activities->max('updated_at'), $this->places->listedForSitemap()->max('updated_at')),
        );

        foreach ($activities as $activity) {
            $path = '/things-to-do/'.$activity->slug;

            if (SitemapRules::isListed($activity, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), $activity->updated_at);
            }
        }
    }
}
