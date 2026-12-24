<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\NewsletterDelivery\SendToSubscriberAction;
use App\Actions\NewsletterIssue\FinishIssueAction;
use App\Actions\NewsletterIssue\HaltSendingAction;
use App\Enums\IssueStatus;
use App\Repositories\NewsletterIssueRepository;
use App\Repositories\SubscriberRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Sends one batch of an issue (the next `batch_size` subscribers after the
 * last one sent), at `rate_per_second`, then queues the next batch or marks
 * the issue sent. An issue that is no longer sending (stopped) ends the
 * chain. Running a batch again sends nothing twice: each copy has its
 * delivery row. A mail server that stays down through every try pauses the
 * issue and tells the owner (HaltSendingAction).
 */
final class SendNewsletterBatchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public int $backoff = 60;

    public function __construct(
        public readonly int $issueId,
        public readonly int $afterSubscriberId,
    ) {}

    public function handle(NewsletterIssueRepository $issues, SubscriberRepository $subscribers, SendToSubscriberAction $send, FinishIssueAction $finish): void
    {
        $issue = $issues->find($this->issueId);

        if ($issue === null || $issue->status !== IssueStatus::Sending) {
            return;
        }

        $ids = $subscribers->confirmedIdsAfter($this->afterSubscriberId, max(1, (int) config('lec.newsletter.batch_size')));

        if ($ids === []) {
            $finish->execute($issue);

            return;
        }

        $pause = (int) round(1_000_000 / max(1, (int) config('lec.newsletter.rate_per_second')));

        foreach ($ids as $index => $id) {
            $subscriber = $subscribers->findWithAreas($id);

            if ($subscriber === null) {
                continue;
            }

            if ($index > 0) {
                Sleep::usleep($pause);
            }

            $send->execute($issue, $subscriber);
        }

        self::dispatch($this->issueId, $ids[array_key_last($ids)]);
    }

    /**
     * The last try failed: pause the issue so the owner can resume it once
     * the mail server is back.
     */
    public function failed(?Throwable $exception): void
    {
        app(HaltSendingAction::class)->execute($this->issueId, 'The mail server refused it after three tries: '.($exception?->getMessage() ?? 'unknown error'));
    }
}
