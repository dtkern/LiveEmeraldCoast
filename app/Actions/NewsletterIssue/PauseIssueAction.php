<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use DomainException;

/**
 * Holds a ready issue back: it is not sent until the owner resumes it.
 */
final readonly class PauseIssueAction
{
    public function __construct(private NewsletterIssueRepository $issues) {}

    public function execute(NewsletterIssue $issue): NewsletterIssue
    {
        if ($issue->status !== IssueStatus::Built) {
            throw new DomainException("The issue for {$issue->sends_on->toDateString()} is {$issue->status->label()}: only a Ready issue can be paused.");
        }

        return $this->issues->update($issue, ['status' => IssueStatus::Paused]);
    }
}
