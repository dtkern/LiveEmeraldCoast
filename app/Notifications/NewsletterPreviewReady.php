<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use App\Services\Newsletter\IssuePreviewUrl;
use App\Services\Newsletter\NewsletterWeek;
use App\Services\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner the week's issue is built: one preview link per area and
 * when it sends. When the issue had to be built at send time, it says the
 * issue went out without a preview, and why.
 */
final class NewsletterPreviewReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $issueId,
        public readonly bool $withoutPreview = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $issues = app(NewsletterIssueRepository::class);
        $issue = NewsletterIssue::query()->findOrFail($this->issueId);
        $sendTime = NewsletterWeek::forDate($issue->sends_on)->sendAt((string) app(Settings::class)->get('newsletter.send_time'))
            ->setTimezone((string) config('lec.display_timezone'))
            ->format('g:i a');

        $mail = (new MailMessage)->subject($this->withoutPreview
            ? "Thursday's newsletter went out without a preview"
            : "Thursday's newsletter is ready: preview it");

        $mail->line($this->withoutPreview
            ? "The issue for Thursday, {$issue->sends_on->format('F j')} is out. Here is what each area got:"
            : "The issue for Thursday, {$issue->sends_on->format('F j')} is built. Here is what each area gets:");

        foreach ($issues->areaRows($issue) as $row) {
            $count = count($row->eventIds());
            $mail->line("{$row->area->name}: {$count} ".($count === 1 ? 'event' : 'events').' · [Preview]('.IssuePreviewUrl::for($issue, $row->area, []).')');
        }

        return $mail
            ->action($this->withoutPreview ? 'See the issue' : 'Open the issue', url('/admin/newsletter-issues/'.$issue->id.'/edit'))
            ->line($this->withoutPreview
                ? "It wasn't built before Thursday at {$sendTime}, so it was built and sent right away."
                : "It sends Thursday at {$sendTime} unless you pause it.");
    }
}
