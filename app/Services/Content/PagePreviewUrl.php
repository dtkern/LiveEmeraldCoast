<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Models\Page;
use Illuminate\Support\Facades\URL;

/**
 * The owner's preview of a page in any status: a signed address valid for
 * MINUTES minutes. Unsigned or expired, it answers 403.
 */
final class PagePreviewUrl
{
    public const int MINUTES = 15;

    public static function for(Page $page): string
    {
        return URL::temporarySignedRoute('pages.preview', now()->addMinutes(self::MINUTES), ['page' => $page->id]);
    }
}
