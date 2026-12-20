<?php

declare(strict_types=1);

namespace App\Actions\Page;

use App\Enums\PublishStatus;
use App\Events\SiteContentChanged;
use App\Models\Page;
use App\Repositories\PageRepository;

/**
 * Takes a page off the site; it stays editable as a draft.
 */
final class UnpublishPageAction
{
    public function __construct(private readonly PageRepository $pages) {}

    public function execute(Page $page): Page
    {
        return tap($this->pages->update($page, ['status' => PublishStatus::Draft]), fn () => SiteContentChanged::dispatch());
    }
}
