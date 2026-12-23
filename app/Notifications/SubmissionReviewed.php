<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The owner's decision on something a member shared (an event, a photo),
 * by mail: live with a link to it, or not approved with the editor's note.
 */
final class SubmissionReviewed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly bool $approved,
        public readonly ?string $note,
        public readonly ?string $url,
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
        if ($this->approved) {
            $mail = (new MailMessage)
                ->subject("Your {$this->kind} is live: {$this->title}")
                ->line("Thanks for sharing \"{$this->title}\". It is now on LiveEmeraldCoast.");

            return $this->url === null ? $mail : $mail->action('See it on LiveEmeraldCoast', $this->url);
        }

        $mail = (new MailMessage)
            ->subject("Your {$this->kind} wasn't approved: {$this->title}")
            ->line("Thanks for sharing \"{$this->title}\". The editor didn't approve it this time.");

        if ($this->note !== null) {
            $mail->line("Note from the editor: {$this->note}");
        }

        return $mail->line('You can change it in your account and send it again.');
    }
}
