<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\SitemapEntry;

/**
 * One kind of public address the sitemap lists. Implementations are tagged
 * SitemapBuilder::SOURCES_TAG in AppServiceProvider (later plans add
 * events, places and activities). Beach access points have no address of
 * their own: they are shown on their beach's map.
 */
interface SitemapSource
{
    /**
     * The published addresses search engines may list.
     *
     * @return iterable<SitemapEntry>
     */
    public function entries(): iterable;
}
