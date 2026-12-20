<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something public changed (a page, post, category, town, area or a site
 * setting was saved, published, unpublished or deleted): caches of public
 * output are stale.
 */
final class SiteContentChanged
{
    use Dispatchable;
}
