<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;

/**
 * Marks an issue sent once its last batch has run. An issue the owner
 * stopped in the meantime stays stopped.
 */
final readonly class FinishIssueAction
{
    public function __construct(private NewsletterIssueRepository $issues) {}

    public function execute(NewsletterIssue $issue): NewsletterIssue
    {
        if ($issue->status !== IssueStatus::Sending) {
            return $issue;
        }

        return $this->issues->update($issue, ['status' => IssueStatus::Sent, 'sent_at' => now()]);
    }
}
