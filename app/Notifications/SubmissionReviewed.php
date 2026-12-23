<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The owner's decision on something a member shared (an event, a photo)
 * or asked for (a claim on a place), by mail: live with a link to it, or
 * not approved with the editor's note.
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
        if ($this->kind === 'claim') {
            return $this->claimMail();
        }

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

    private function claimMail(): MailMessage
    {
        if ($this->approved) {
            $mail = (new MailMessage)
                ->subject("You now manage {$this->title}")
                ->line("You can now change {$this->title}'s hours, phone, website, description and photo on LiveEmeraldCoast.");

            return $this->url === null ? $mail : $mail->action('Open my places', $this->url);
        }

        $mail = (new MailMessage)
            ->subject("Your claim wasn't approved: {$this->title}")
            ->line("Thanks for asking to manage {$this->title}. The editor didn't approve it this time.");

        if ($this->note !== null) {
            $mail->line("Note from the editor: {$this->note}");
        }

        return $mail->line('You can ask again from the page with a business phone or email we can check.');
    }
}
