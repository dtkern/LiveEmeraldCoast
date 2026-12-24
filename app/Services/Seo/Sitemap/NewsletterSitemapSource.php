<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The newsletter signup page, linked from every footer. Its confirm,
 * unsubscribe and areas pages are signed and never listed.
 */
final readonly class NewsletterSitemapSource implements SitemapSource
{
    public function entries(): iterable
    {
        yield new SitemapEntry(SeoMetaBuilder::canonicalFor('/newsletter'), null);
    }
}
