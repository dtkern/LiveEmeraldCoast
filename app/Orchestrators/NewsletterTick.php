<?php

declare(strict_types=1);

namespace App\Orchestrators;

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Actions\NewsletterIssue\HaltSendingAction;
use App\Actions\NewsletterIssue\OpenIssueAction;
use App\Actions\NewsletterIssue\SkipIssueAction;
use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Notifications\NewsletterPreviewReady;
use App\Notifications\NewsletterSkipped;
use App\Repositories\NewsletterIssueRepository;
use App\Repositories\UserRepository;
use App\Services\Newsletter\NewsletterWeek;
use App\Services\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * The newsletter's clock, run every minute (`lec:newsletter:run`). For the
 * coming Thursday's issue it takes the first step that is due:
 *
 * 1. past the catch-up time (Thursday noon) and not out: skip it, and tell
 *    the owner unless they had paused it;
 * 2. past the send time with no build: build, send, and tell the owner it
 *    went without a preview;
 * 3. past the send time and ready: send;
 * 4. past the build time (Wednesday) with no build: build and mail the
 *    owner the preview.
 *
 * An issue the owner built before the week's build time (a week planned
 * ahead) counts as not built: it is built again then, so new events are in
 * it and the owner gets the preview.
 *
 * Before all that, whether or not the newsletter is on, a send that has had
 * no copy out for STALL_MINUTES is paused and the owner told.
 *
 * Each step moves the issue to a state the step no longer matches, so a
 * second tick (or a scheduler that was down and catches up) does each once.
 */
final readonly class NewsletterTick
{
    public const string REASON_PAUSED = 'Paused by you';

    public const string REASON_LATE = 'Not sent by Thursday noon';

    /** A send with no copy out for this long has stalled: it is paused and the owner told. */
    public const int STALL_MINUTES = 30;

    public function __construct(
        private Settings $settings,
        private NewsletterIssueRepository $issues,
        private UserRepository $users,
        private OpenIssueAction $open,
        private BuildIssueAction $build,
        private SkipIssueAction $skip,
        private SendIssueOrchestrator $send,
        private HaltSendingAction $halt,
    ) {}

    public function run(CarbonImmutable $now): void
    {
        foreach ($this->issues->stalledSending($now->subMinutes(self::STALL_MINUTES)) as $stalled) {
            $this->halt->execute($stalled->id, 'No copy went out for '.self::STALL_MINUTES.' minutes.');
        }

        if (! (bool) $this->settings->get('newsletter.on')) {
            return;
        }

        $week = NewsletterWeek::upcoming($now);
        $issue = $this->issues->findBySendsOn($week->sendsOn());
        $status = $issue?->status;
        $buildAt = $week->buildAt((string) $this->settings->get('newsletter.build_time'));
        $unbuilt = $issue === null || $status === IssueStatus::Draft
            || ($status === IssueStatus::Built && $issue->built_at !== null && $issue->built_at->lessThan($buildAt));

        if ($now->greaterThanOrEqualTo($week->catchUpUntil())) {
            if ($issue === null || ! $status->isClosed()) {
                $this->skipLate($issue ?? $this->open->execute($week), $status === IssueStatus::Paused);
            }

            return;
        }

        if ($now->greaterThanOrEqualTo($week->sendAt((string) $this->settings->get('newsletter.send_time')))) {
            if ($unbuilt) {
                $issue = $this->build->execute($week);
                $this->issues->update($issue, ['sent_without_preview' => true]);
                $this->notifyOwner(new NewsletterPreviewReady($issue->id, withoutPreview: true));
            }

            if ($issue->status === IssueStatus::Built) {
                $this->send->start($issue);
            }

            return;
        }

        if ($unbuilt && $now->greaterThanOrEqualTo($buildAt)) {
            $issue = $this->build->execute($week);
            $this->notifyOwner(new NewsletterPreviewReady($issue->id));
        }
    }

    private function skipLate(NewsletterIssue $issue, bool $paused): void
    {
        $reason = $paused ? self::REASON_PAUSED : self::REASON_LATE;

        if ($this->skip->execute($issue, $reason) && ! $paused) {
            $this->notifyOwner(new NewsletterSkipped($issue->id, $issue->sends_on->format('F j'), $reason));
        }
    }

    private function notifyOwner(NewsletterPreviewReady|NewsletterSkipped $notification): void
    {
        $owner = $this->users->owner();

        if ($owner === null) {
            Log::warning('Newsletter: no owner to tell', ['notification' => $notification::class]);

            return;
        }

        $owner->notify($notification);
    }
}
