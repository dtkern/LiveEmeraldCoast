<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\HasSeoFields;

/**
 * A subject without SEO fields of its own (an area or town without an intro
 * page, the area list): SeoMetaBuilder falls back to its generated values.
 */
final readonly class NoSeoFields implements HasSeoFields
{
    public function seoField(string $name): mixed
    {
        return null;
    }
}
