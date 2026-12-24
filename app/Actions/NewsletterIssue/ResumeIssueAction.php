<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use App\Services\Newsletter\NewsletterWeek;
use App\Services\Settings\Settings;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * Makes a paused issue ready again, to go out at its send time. Once the
 * send time has passed, an issue paused before it started stays paused (the
 * week is skipped at noon); one the mail server stopped part way can still
 * be resumed until Thursday noon, and goes on with the readers who haven't
 * had it.
 */
final readonly class ResumeIssueAction
{
    public function __construct(
        private NewsletterIssueRepository $issues,
        private Settings $settings,
    ) {}

    public function execute(NewsletterIssue $issue): NewsletterIssue
    {
        $week = NewsletterWeek::forDate($issue->sends_on);
        $sendAt = $week->sendAt((string) $this->settings->get('newsletter.send_time'));

        if ($issue->status === IssueStatus::Paused && $issue->send_started_at !== null && CarbonImmutable::now()->greaterThanOrEqualTo($week->catchUpUntil())) {
            throw new DomainException("It's past Thursday noon, so the rest of this week's readers don't get it.");
        }

        if ($issue->status === IssueStatus::Paused && $issue->send_started_at === null && CarbonImmutable::now()->greaterThanOrEqualTo($sendAt)) {
            throw new DomainException("It's past the send time, so this week's issue stays paused and is skipped at noon.");
        }

        if (! $this->issues->transition($issue, [IssueStatus::Paused], ['status' => IssueStatus::Built])) {
            throw new DomainException("The issue for {$issue->sends_on->toDateString()} is {$issue->status->label()}: only a Paused issue can be resumed.");
        }

        return $issue;
    }
}
