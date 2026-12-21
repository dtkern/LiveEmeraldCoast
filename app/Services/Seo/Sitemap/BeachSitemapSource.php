<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Repositories\PageRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The list of beaches and every visible beach, unless its intro page hides
 * it from search.
 */
final readonly class BeachSitemapSource implements SitemapSource
{
    public function __construct(
        private BeachRepository $beaches,
        private PageRepository $pages,
    ) {}

    public function entries(): iterable
    {
        $beaches = $this->beaches->visible();
        $intros = $this->pages->introPagesOf((new Beach)->getMorphClass());

        yield new SitemapEntry(SeoMetaBuilder::canonicalFor('/beaches'), $beaches->max('updated_at'));

        foreach ($beaches as $beach) {
            $path = '/beaches/'.$beach->slug;
            $intro = $intros->get($beach->id);

            if (SitemapRules::isListed($intro, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), SitemapRules::latest($beach->updated_at, $intro?->isPublished() ? $intro->updated_at : null));
            }
        }
    }
}
