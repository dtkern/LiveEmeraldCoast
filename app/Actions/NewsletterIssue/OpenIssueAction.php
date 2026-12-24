<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Models\Area;
use App\Models\NewsletterIssue;
use App\Repositories\AreaRepository;
use App\Repositories\NewsletterIssueRepository;
use App\Services\Newsletter\NewsletterWeek;

/**
 * Opens a week's issue: a draft when it is new, with one row per area (an
 * area added since gets its row). Running it again changes nothing.
 */
final readonly class OpenIssueAction
{
    public function __construct(
        private NewsletterIssueRepository $issues,
        private AreaRepository $areas,
    ) {}

    public function execute(NewsletterWeek $week): NewsletterIssue
    {
        $issue = $this->issues->firstOrCreate($week->sendsOn());
        $this->issues->ensureAreaRows($issue, array_values($this->areas->ordered()->map(fn (Area $area): int => $area->id)->all()));

        return $issue;
    }
}
