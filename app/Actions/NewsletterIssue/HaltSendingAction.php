<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Notifications\NewsletterSendFailed;
use App\Repositories\NewsletterDeliveryRepository;
use App\Repositories\NewsletterIssueRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Log;

/**
 * A send that stopped (the mail server refused it, or nothing went out for a
 * while): the issue goes from Sending to Paused, so
 * the owner can resume it once the server is back (the readers who got it
 * are not mailed again), and the owner hears how far it got. An issue that
 * is no longer sending is left as it is.
 */
final readonly class HaltSendingAction
{
    public function __construct(
        private NewsletterIssueRepository $issues,
        private NewsletterDeliveryRepository $deliveries,
        private UserRepository $users,
    ) {}

    public function execute(int $issueId, string $error): void
    {
        $issue = $this->issues->find($issueId);

        if ($issue === null || ! $this->issues->transition($issue, [IssueStatus::Sending], ['status' => IssueStatus::Paused])) {
            return;
        }

        Log::error('Newsletter send stopped by the mail server', ['issue' => $issue->id, 'error' => $error]);

        $this->users->owner()?->notify(new NewsletterSendFailed(
            $issue->id,
            $issue->sends_on->format('F j'),
            $this->deliveries->stats($issue)->sent,
            $error,
        ));
    }
}
