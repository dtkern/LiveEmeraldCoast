<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Models\Area;
use App\Repositories\AreaRepository;
use App\Repositories\PageRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The list of areas and every area, unless its intro page hides it from search.
 */
final readonly class AreaSitemapSource implements SitemapSource
{
    public function __construct(
        private AreaRepository $areas,
        private PageRepository $pages,
    ) {}

    public function entries(): iterable
    {
        $areas = $this->areas->ordered();
        $intros = $this->pages->introPagesOf((new Area)->getMorphClass());

        yield new SitemapEntry(SeoMetaBuilder::canonicalFor('/areas'), $areas->max('updated_at'));

        foreach ($areas as $area) {
            $path = '/areas/'.$area->slug;
            $intro = $intros->get($area->id);

            if (SitemapRules::isListed($intro, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), SitemapRules::latest($area->updated_at, $intro?->isPublished() ? $intro->updated_at : null));
            }
        }
    }
}
