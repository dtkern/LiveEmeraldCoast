<?php

declare(strict_types=1);

namespace App\Actions\Page;

use App\Enums\PublishStatus;
use App\Events\SiteContentChanged;
use App\Models\Page;
use App\Repositories\PageRepository;

/**
 * Makes a page public; the first publish date is kept.
 */
final class PublishPageAction
{
    public function __construct(private readonly PageRepository $pages) {}

    public function execute(Page $page): Page
    {
        return tap($this->pages->update($page, [
            'status' => PublishStatus::Published,
            'published_at' => $page->published_at ?? now(),
        ]), fn () => SiteContentChanged::dispatch());
    }
}
