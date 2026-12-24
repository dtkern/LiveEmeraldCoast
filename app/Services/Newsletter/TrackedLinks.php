<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Contracts\NewsletterLinks;
use App\Models\NewsletterDelivery;
use Illuminate\Support\Facades\URL;

/**
 * The links of a real send: every link goes through the click counter,
 * signed so it can't be changed to lead elsewhere, and the open picture and
 * unsubscribe link carry the delivery's token.
 */
final readonly class TrackedLinks implements NewsletterLinks
{
    public function __construct(private NewsletterDelivery $delivery) {}

    public function to(string $url, string $key, ?int $houseAdId = null): string
    {
        $parameters = ['token' => $this->delivery->token, 'to' => $url, 'k' => $key];

        if ($houseAdId !== null) {
            $parameters['ad'] = $houseAdId;
        }

        return $this->absolute(URL::signedRoute('newsletter.click', $parameters, absolute: false));
    }

    public function openPixel(): string
    {
        return $this->absolute(route('newsletter.open', ['token' => $this->delivery->token], absolute: false));
    }

    public function unsubscribe(): string
    {
        return URL::signedRoute('newsletter.unsubscribe.store', [
            'subscriber' => $this->delivery->subscriber_id,
            'd' => $this->delivery->token,
        ]);
    }

    public function changeAreas(): string
    {
        return $this->absolute(URL::signedRoute('newsletter.areas', ['subscriber' => $this->delivery->subscriber_id], absolute: false));
    }

    /**
     * Mail is built in the queue, where there is no request to take the host
     * from: links always use the site's address.
     */
    private function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
