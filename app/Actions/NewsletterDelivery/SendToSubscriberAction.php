<?php

declare(strict_types=1);

namespace App\Actions\NewsletterDelivery;

use App\Enums\DeliveryStatus;
use App\Enums\SubscriberStatus;
use App\Mail\NewsletterIssueMail;
use App\Models\Area;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Subscriber;
use App\Repositories\NewsletterDeliveryRepository;
use App\Services\Newsletter\IssueComposer;
use App\Services\Newsletter\TrackedLinks;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * Sends one subscriber their copy of an issue, for the areas they have now.
 * The delivery row is written first, so a batch that runs again never mails
 * twice; an address that is no longer subscribed gets nothing. A server
 * that refuses this one address (a permanent 5xx answer) marks the delivery
 * failed and the send goes on. A server that is down (no connection, refused
 * credentials, a 4xx such as SES's sending quota) drops the delivery row and
 * rethrows, so the batch retries and this reader is mailed then.
 */
final readonly class SendToSubscriberAction
{
    /** SMTP answers that refuse the site's login, not the reader's address. */
    private const array LOGIN_REFUSED = [530, 534, 535];

    public function __construct(
        private NewsletterDeliveryRepository $deliveries,
        private IssueComposer $composer,
    ) {}

    public function execute(NewsletterIssue $issue, Subscriber $subscriber): ?NewsletterDelivery
    {
        if ($subscriber->status !== SubscriberStatus::Confirmed || $this->deliveries->forIssueAndSubscriber($issue->id, $subscriber->id) !== null) {
            return null;
        }

        $home = $subscriber->homeArea;
        $extras = array_values($subscriber->extraAreas->sortBy([['position', 'asc'], ['id', 'asc']])->all());

        try {
            $delivery = $this->deliveries->create([
                'newsletter_issue_id' => $issue->id,
                'subscriber_id' => $subscriber->id,
                'token' => Str::random(32),
                'home_area_id' => $home->id,
                'extra_area_ids' => array_map(fn (Area $area): int => $area->id, $extras),
                'status' => DeliveryStatus::Sent,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $content = $this->composer->compose($issue, $home, $extras);
        $mail = new NewsletterIssueMail($issue, $home, $content, new TrackedLinks($delivery), extraHeaders: $this->sesHeaders($delivery));

        try {
            Mail::mailer((string) config('lec.newsletter.mailer'))->to($subscriber->email)->send($mail);
        } catch (TransportExceptionInterface $exception) {
            if (self::isOutage($exception)) {
                $this->deliveries->delete($delivery);

                throw $exception;
            }

            Log::warning('Newsletter send failed', ['delivery' => $delivery->id, 'issue' => $issue->id, 'error' => $exception->getMessage()]);

            return $this->deliveries->update($delivery, ['status' => DeliveryStatus::Failed]);
        }

        return $this->deliveries->update($delivery, ['sent_at' => now()]);
    }

    /**
     * Whether the server is down for everyone rather than refusing this
     * address: no SMTP answer at all, an answer of 4xx (try again later), or a
     * refused login (530, 534, 535).
     */
    private static function isOutage(TransportExceptionInterface $exception): bool
    {
        $code = (int) $exception->getCode();

        return ! $exception instanceof UnexpectedResponseException
            || $code < 500
            || in_array($code, self::LOGIN_REFUSED, true);
    }

    /**
     * The headers that tie SES's reports back to the delivery.
     *
     * @return array<string, string>
     */
    private function sesHeaders(NewsletterDelivery $delivery): array
    {
        $set = config('lec.newsletter.configuration_set');
        $headers = ['X-SES-MESSAGE-TAGS' => 'delivery='.$delivery->token];

        if (is_string($set) && $set !== '') {
            $headers['X-SES-CONFIGURATION-SET'] = $set;
        }

        return $headers;
    }
}
