<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use DomainException;

/**
 * Makes a paused issue ready again, to go out at its send time.
 */
final readonly class ResumeIssueAction
{
    public function __construct(private NewsletterIssueRepository $issues) {}

    public function execute(NewsletterIssue $issue): NewsletterIssue
    {
        if ($issue->status !== IssueStatus::Paused) {
            throw new DomainException("The issue for {$issue->sends_on->toDateString()} is {$issue->status->label()}: only a Paused issue can be resumed.");
        }

        return $this->issues->update($issue, ['status' => IssueStatus::Built]);
    }
}
