<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Repositories\EventRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The events list and every listed event, unless the owner hid it from
 * search or pointed its canonical address elsewhere.
 */
final readonly class EventSitemapSource implements SitemapSource
{
    public function __construct(private EventRepository $events) {}

    public function entries(): iterable
    {
        $events = $this->events->listedForSitemap();

        yield new SitemapEntry(SeoMetaBuilder::canonicalFor('/events'), $events->max('updated_at'));

        foreach ($events as $event) {
            $path = '/events/'.$event->slug;

            if (SitemapRules::isListed($event, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), $event->updated_at);
            }
        }
    }
}
