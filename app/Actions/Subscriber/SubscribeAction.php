<?php

declare(strict_types=1);

namespace App\Actions\Subscriber;

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Notifications\ConfirmSubscription;
use App\Repositories\AreaRepository;
use App\Repositories\SubscriberRepository;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;

/**
 * Signs an address up for the newsletter (trimmed and lowercased first). A
 * new address is created waiting for confirmation and mailed the link; a
 * waiting one gets its areas updated and the link again only once
 * RESEND_MINUTES have passed; a subscribed one is left as it is; an
 * unsubscribed or suppressed one waits for confirmation again, keeping its
 * opt-out time (or suppression reason) until it confirms. Two posts racing for a new address end on one row (the
 * second continues with the row the first created). The caller answers the
 * same in every case, so the form tells no one whether an address is known.
 */
final readonly class SubscribeAction
{
    public const int RESEND_MINUTES = 10;

    public function __construct(
        private SubscriberRepository $subscribers,
        private AreaRepository $areas,
    ) {}

    /**
     * @param  list<int>  $extraAreaIds
     */
    public function execute(string $email, int $homeAreaId, array $extraAreaIds, ?string $source): Subscriber
    {
        $email = mb_strtolower(trim($email));

        Validator::make(['email' => $email, 'home_area_id' => $homeAreaId], [
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'home_area_id' => ['required', 'integer', 'exists:areas,id'],
        ], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter a valid email address.',
            'home_area_id.exists' => 'Choose your area.',
        ])->validate();

        $extra = array_values(array_diff($this->areas->existingIds(array_values(array_unique($extraAreaIds))), [$homeAreaId]));
        $source = $source === null ? null : mb_substr($source, 0, 255);
        $subscriber = $this->subscribers->findByEmail($email) ?? $this->subscribers->createOrFirst($email, [
            'home_area_id' => $homeAreaId,
            'status' => SubscriberStatus::Pending,
            'source' => $source,
        ]);

        if ($subscriber->wasRecentlyCreated) {
            $this->subscribers->syncExtraAreas($subscriber, $extra);

            return $this->mail($subscriber);
        }

        if ($subscriber->status === SubscriberStatus::Confirmed) {
            return $subscriber;
        }

        $this->subscribers->update($subscriber, [
            'home_area_id' => $homeAreaId,
            'status' => SubscriberStatus::Pending,
        ]);
        $this->subscribers->syncExtraAreas($subscriber, $extra);

        $sentAt = $subscriber->confirmation_sent_at;

        return $sentAt !== null && $sentAt->greaterThan(now()->subMinutes(self::RESEND_MINUTES)) ? $subscriber : $this->mail($subscriber);
    }

    private function mail(Subscriber $subscriber): Subscriber
    {
        Notification::route('mail', $subscriber->email)->notify(new ConfirmSubscription($subscriber->id));

        return $this->subscribers->update($subscriber, ['confirmation_sent_at' => now()]);
    }
}
