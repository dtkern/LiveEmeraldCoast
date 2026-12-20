<?php

declare(strict_types=1);

namespace App\Actions\Page;

use App\Enums\PageKind;
use App\Events\SiteContentChanged;
use App\Models\Page;
use App\Repositories\PageRepository;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a page; the home page cannot be deleted.
 */
final class DeletePageAction
{
    public function __construct(private readonly PageRepository $pages) {}

    public function execute(Page $page): void
    {
        if ($page->kind === PageKind::Home) {
            throw ValidationException::withMessages(['page' => 'The home page cannot be deleted.']);
        }

        $this->pages->delete($page);
        SiteContentChanged::dispatch();
    }
}
