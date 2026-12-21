<?php

declare(strict_types=1);

namespace App\Services\Sources;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * The HTTP client every outside source is called with: it says who we are
 * (NWS refuses a request without a User-Agent), gives up after 20 seconds
 * and retries a dropped connection, a 429 or a 5xx twice.
 */
final readonly class SourceHttp
{
    private const int TIMEOUT_SECONDS = 20;

    private const int CONNECT_TIMEOUT_SECONDS = 10;

    private const int ATTEMPTS = 3;

    private const int RETRY_DELAY_MILLISECONDS = 1000;

    public function __construct(private HttpFactory $http) {}

    public function client(): PendingRequest
    {
        return $this->http
            ->withHeaders([
                'User-Agent' => self::userAgent(),
                'Accept' => 'application/json, application/geo+json',
            ])
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->retry(self::ATTEMPTS, self::RETRY_DELAY_MILLISECONDS, self::isWorthRetrying(...));
    }

    /**
     * `LiveEmeraldCoast/1.0 (+{APP_URL}; {contact})`, without the contact when none is set.
     */
    public static function userAgent(): string
    {
        $contact = config('lec.sources.contact');
        $about = rtrim((string) config('app.url'), '/');

        if (is_string($contact) && trim($contact) !== '') {
            $about .= '; '.trim($contact);
        }

        return "LiveEmeraldCoast/1.0 (+{$about})";
    }

    private static function isWorthRetrying(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        return $exception instanceof RequestException
            && ($exception->response->serverError() || $exception->response->status() === 429);
    }
}
