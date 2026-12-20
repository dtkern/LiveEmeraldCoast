<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Repositories\PageRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The published home page and the owner's published pages.
 */
final readonly class PageSitemapSource implements SitemapSource
{
    public function __construct(private PageRepository $pages) {}

    public function entries(): iterable
    {
        $home = $this->pages->home();

        if ($home !== null && $home->isPublished() && SitemapRules::isListed($home, '/')) {
            yield new SitemapEntry(SeoMetaBuilder::canonicalFor('/'), $home->updated_at);
        }

        foreach ($this->pages->publishedIndexable() as $page) {
            $path = '/'.$page->slug;

            if (SitemapRules::isListed($page, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), $page->updated_at);
            }
        }
    }
}
