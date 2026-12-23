<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * The newsletter confirmation, sent to the address on demand: a signed
 * link, valid for 7 days, that subscribes it.
 */
final class ConfirmSubscription extends Notification implements ShouldQueue
{
    use Queueable;

    public const int VALID_DAYS = 7;

    public function __construct(public readonly int $subscriberId) {}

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
            ->subject('Confirm your LiveEmeraldCoast newsletter')
            ->line("Thanks for signing up for the weekly LiveEmeraldCoast newsletter: this weekend's events, beach conditions and new places, every Thursday.")
            ->action('Yes, sign me up', URL::temporarySignedRoute('newsletter.confirm', now()->addDays(self::VALID_DAYS), ['subscriber' => $this->subscriberId]))
            ->line("If you didn't sign up, ignore this email and you won't hear from us.");
    }
}
