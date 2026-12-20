<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * A record with the SEO columns (App\Support\SeoColumns): pages, posts,
 * categories. SeoMetaBuilder reads them through seoField().
 */
interface HasSeoFields
{
    /**
     * One of SeoColumns::FIELDS.
     */
    public function seoField(string $name): mixed;
}
