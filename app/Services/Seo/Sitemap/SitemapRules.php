<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\HasSeoFields;
use App\Services\Seo\SeoMetaBuilder;
use Carbon\CarbonInterface;

/**
 * What the sources share: a record is listed unless it is noindex or its
 * canonical address points elsewhere.
 */
final class SitemapRules
{
    public static function isListed(?HasSeoFields $subject, string $path): bool
    {
        if ($subject === null) {
            return true;
        }

        if ((bool) $subject->seoField('noindex')) {
            return false;
        }

        $canonical = $subject->seoField('canonical_url');

        return ! is_string($canonical) || trim($canonical) === ''
            || rtrim(trim($canonical), '/') === rtrim(SeoMetaBuilder::canonicalFor($path), '/');
    }

    public static function latest(?CarbonInterface ...$dates): ?CarbonInterface
    {
        $latest = null;

        foreach ($dates as $date) {
            if ($date !== null && ($latest === null || $date->greaterThan($latest))) {
                $latest = $date;
            }
        }

        return $latest;
    }
}
