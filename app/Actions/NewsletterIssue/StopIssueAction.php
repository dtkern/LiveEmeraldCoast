<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use DomainException;

/**
 * Stops an issue part way: batches already queued see the state and send
 * nothing more. What has gone out stays out.
 */
final readonly class StopIssueAction
{
    public function __construct(private NewsletterIssueRepository $issues) {}

    public function execute(NewsletterIssue $issue): NewsletterIssue
    {
        if ($issue->status !== IssueStatus::Sending) {
            throw new DomainException("The issue for {$issue->sends_on->toDateString()} is {$issue->status->label()}: only an issue that is sending can be stopped.");
        }

        return $this->issues->update($issue, ['status' => IssueStatus::Stopped]);
    }
}
