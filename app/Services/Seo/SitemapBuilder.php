<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Contracts\SitemapSource;
use App\Services\Settings\Settings;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * `/sitemap.xml`: the entries of every tagged SitemapSource, each address
 * once, kept in the cache for CACHE_MINUTES and dropped on
 * SiteContentChanged (FlushSitemapCache). Empty while the whole site is
 * hidden from search (`seo.noindex_all`).
 */
final readonly class SitemapBuilder
{
    public const string SOURCES_TAG = 'lec.sitemap_sources';

    public const string CACHE_KEY = 'lec.sitemap.xml';

    public const int CACHE_MINUTES = 60;

    /** Written here: Blade reads a literal `<?xml` as a PHP open tag when short_open_tag is on. */
    private const string XML_DECLARATION = '<?xml version="1.0" encoding="UTF-8"?>';

    /**
     * @param  iterable<SitemapSource>  $sources
     */
    public function __construct(
        private iterable $sources,
        private Settings $settings,
        private Cache $cache,
    ) {}

    public function xml(): string
    {
        return $this->cache->remember(self::CACHE_KEY, self::CACHE_MINUTES * 60, fn (): string => self::XML_DECLARATION."\n".view('site.seo.sitemap', [
            'urls' => $this->urls(),
        ])->render());
    }

    public function flush(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @return list<array{loc: string, lastmod: string|null}>
     */
    private function urls(): array
    {
        if ((bool) $this->settings->get('seo.noindex_all')) {
            return [];
        }

        $urls = [];

        foreach ($this->sources as $source) {
            foreach ($source->entries() as $entry) {
                $urls[$entry->url] ??= ['loc' => $entry->url, 'lastmod' => $entry->lastModified?->toAtomString()];
            }
        }

        return array_values($urls);
    }
}
