<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner a send stopped (the mail server refused it, or nothing
 * went out for a while), how far it got, and how to finish it.
 */
final class NewsletterSendFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $issueId,
        public readonly string $sendsOn,
        public readonly int $sent,
        public readonly string $error,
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
        $readers = $this->sent === 1 ? '1 reader' : "{$this->sent} readers";

        return (new MailMessage)
            ->subject("Thursday's newsletter stopped sending")
            ->line("Sending the issue for Thursday, {$this->sendsOn} stopped, so it is paused. {$readers} got it.")
            ->line("What happened: {$this->error}")
            ->line('Check the newsletter mail settings (runbook, "Newsletter through Amazon SES"), then press Resume on the issue before Thursday noon. It goes on with the readers who have not had it.')
            ->action('Open the issue', url('/admin/newsletter-issues/'.$this->issueId.'/edit'));
    }
}
