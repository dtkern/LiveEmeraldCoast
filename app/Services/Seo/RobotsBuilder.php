<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Services\Settings\Settings;

/**
 * `/robots.txt`: crawlers may read everything but the dashboard and the
 * previews, or nothing while the whole site is hidden (`seo.noindex_all`);
 * and where the sitemap is.
 */
final readonly class RobotsBuilder
{
    public const array DISALLOWED = ['/admin', '/preview'];

    public function __construct(private Settings $settings) {}

    public function text(): string
    {
        $disallow = (bool) $this->settings->get('seo.noindex_all') ? ['/'] : self::DISALLOWED;
        $lines = implode("\n", array_map(fn (string $path): string => "Disallow: {$path}", $disallow));

        return "User-agent: *\n{$lines}\n\nSitemap: ".SeoMetaBuilder::canonicalFor('/sitemap.xml')."\n";
    }
}
