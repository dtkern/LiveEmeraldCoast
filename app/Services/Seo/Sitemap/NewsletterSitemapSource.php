<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The newsletter page, linked from every footer (no last change: its text
 * lives in the view).
 */
final readonly class NewsletterSitemapSource implements SitemapSource
{
    public function entries(): iterable
    {
        yield new SitemapEntry(SeoMetaBuilder::canonicalFor('/newsletter'), null);
    }
}
