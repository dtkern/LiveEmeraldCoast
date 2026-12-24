<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;

/**
 * Gives up on a week's issue: it is not sent, with the reason shown in the
 * dashboard. Only an issue that hasn't started going out can be skipped;
 * returns whether this call skipped it (a second call does nothing).
 */
final readonly class SkipIssueAction
{
    public function __construct(private NewsletterIssueRepository $issues) {}

    public function execute(NewsletterIssue $issue, string $reason): bool
    {
        return $this->issues->transition(
            $issue,
            [IssueStatus::Draft, IssueStatus::Built, IssueStatus::Paused],
            ['status' => IssueStatus::Skipped->value, 'skip_reason' => mb_substr($reason, 0, 255)],
        );
    }
}
