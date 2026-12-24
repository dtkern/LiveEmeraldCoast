<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Models\Area;
use App\Models\NewsletterIssue;
use Illuminate\Support\Facades\URL;

/**
 * The owner's preview of an issue as a reader of the given areas gets it:
 * a signed address valid for DAYS days (it is mailed on Wednesday and used
 * until the issue is out). Unsigned, changed or expired, it answers 403.
 */
final class IssuePreviewUrl
{
    public const int DAYS = 7;

    /**
     * @param  list<int>  $extraIds
     */
    public static function for(NewsletterIssue $issue, Area $home, array $extraIds): string
    {
        return URL::temporarySignedRoute('newsletter.preview', now()->addDays(self::DAYS), [
            'issue' => $issue->id,
            'home' => $home->id,
            'extras' => $extraIds,
        ]);
    }
}
