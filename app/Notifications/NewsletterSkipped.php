<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner a week's issue was not sent, and why.
 */
final class NewsletterSkipped extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $issueId,
        public readonly string $sendsOn,
        public readonly string $reason,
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
        return (new MailMessage)
            ->subject("This week's newsletter was not sent")
            ->line("The issue for Thursday, {$this->sendsOn} was not sent: {$this->reason}.")
            ->line('It goes out only until Thursday noon, so readers never get the weekend news on Friday. Next week builds as usual.')
            ->action('Open the issue', url('/admin/newsletter-issues/'.$this->issueId.'/edit'));
    }
}
