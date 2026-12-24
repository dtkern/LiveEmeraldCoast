<?php

declare(strict_types=1);

namespace App\Orchestrators;

use App\Enums\IssueStatus;
use App\Jobs\SendNewsletterBatchJob;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Starts sending a ready issue: marks it sending and queues its first batch
 * (each batch queues the next). Only a Ready issue can start; the row lock
 * makes two starts end in one send.
 */
final readonly class SendIssueOrchestrator
{
    public function __construct(private NewsletterIssueRepository $issues) {}

    public function start(NewsletterIssue $issue): void
    {
        DB::transaction(function () use ($issue): void {
            $locked = $this->issues->lockForUpdate($issue);

            if ($locked->status !== IssueStatus::Built) {
                throw new DomainException("The issue for {$locked->sends_on->toDateString()} is {$locked->status->label()}, not Ready: it cannot be sent.");
            }

            $this->issues->update($locked, ['status' => IssueStatus::Sending, 'send_started_at' => now()]);
            $issue->setRawAttributes($locked->getAttributes(), true);
        });

        SendNewsletterBatchJob::dispatch($issue->id, 0);
    }
}
