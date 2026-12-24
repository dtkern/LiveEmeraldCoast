<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use App\Services\Newsletter\IssuePicker;
use App\Services\Newsletter\NewsletterWeek;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Builds (or rebuilds) a week's issue: opens it, writes each area's picks
 * and marks it ready. A paused issue stays paused; one that is sending,
 * sent, stopped or skipped is refused, checked on the locked row so a send
 * starting at the same moment can't be undone. The same data gives the same
 * picks.
 */
final readonly class BuildIssueAction
{
    public function __construct(
        private OpenIssueAction $open,
        private NewsletterIssueRepository $issues,
        private IssuePicker $picker,
    ) {}

    public function execute(NewsletterWeek $week): NewsletterIssue
    {
        $issue = $this->open->execute($week);

        return DB::transaction(function () use ($issue, $week): NewsletterIssue {
            $issue = $this->issues->lockForUpdate($issue);

            if ($issue->status->isClosed()) {
                throw new DomainException("The issue for {$issue->sends_on->toDateString()} is {$issue->status->label()} and can no longer be built.");
            }

            foreach ($this->issues->areaRows($issue) as $row) {
                $this->issues->updateArea($row, $this->picker->forArea($row->area, $week, $row->pinned_place_id, $issue));
            }

            return $this->issues->update($issue, [
                'status' => $issue->status === IssueStatus::Paused ? IssueStatus::Paused : IssueStatus::Built,
                'built_at' => now(),
            ]);
        });
    }
}
