<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Models\Town;
use App\Repositories\PageRepository;
use App\Repositories\TownRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * Visible towns, unless their intro page hides them from search, and the
 * weekend page of each listed town (it changes every week, so no last
 * change).
 */
final readonly class TownSitemapSource implements SitemapSource
{
    public function __construct(
        private TownRepository $towns,
        private PageRepository $pages,
    ) {}

    public function entries(): iterable
    {
        $intros = $this->pages->introPagesOf((new Town)->getMorphClass());

        foreach ($this->towns->allVisible() as $town) {
            $path = '/towns/'.$town->slug;
            $intro = $intros->get($town->id);

            if (SitemapRules::isListed($intro, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), SitemapRules::latest($town->updated_at, $intro?->isPublished() ? $intro->updated_at : null));
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path.'/this-weekend'), null);
            }
        }
    }
}
