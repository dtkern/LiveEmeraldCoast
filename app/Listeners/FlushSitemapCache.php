<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\SiteContentChanged;
use App\Services\Seo\SitemapBuilder;

final readonly class FlushSitemapCache
{
    public function __construct(private SitemapBuilder $sitemap) {}

    public function handle(SiteContentChanged $event): void
    {
        $this->sitemap->flush();
    }
}
