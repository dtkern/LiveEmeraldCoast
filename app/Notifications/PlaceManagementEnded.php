<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a member that the owner took back a place they managed.
 */
final class PlaceManagementEnded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $placeName,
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
            ->subject("You no longer manage {$this->placeName}")
            ->line("The editor has taken {$this->placeName} back, so you can no longer change it on LiveEmeraldCoast. The changes you made stay on its page.")
            ->line('If this is a mistake, you can ask to manage it again from the page.');
    }
}
