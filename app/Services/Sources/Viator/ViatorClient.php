<?php

declare(strict_types=1);

namespace App\Services\Sources\Viator;

use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Viator Partner API v2, basic affiliate access: the destination list and
 * a bounded product search (the docs forbid using the search to ingest the
 * catalog). Rate limits are per endpoint over 10 seconds; a 429 is tried
 * once more after its Retry-After.
 */
final readonly class ViatorClient
{
    public const int DEFAULT_RETRY_AFTER_SECONDS = 10;

    /** A longer Retry-After would hold the queue worker; the run fails instead. */
    public const int MAX_RETRY_AFTER_SECONDS = 60;

    public function __construct(private SourceHttp $http) {}

    /**
     * @return list<array<string, mixed>>
     *
     * @throws SourceException
     */
    public function destinations(): array
    {
        $body = $this->send(fn (PendingRequest $request): Response => $request->get('/destinations'));

        return self::listOf($body['destinations'] ?? null);
    }

    /**
     * The destination's products, best rated first.
     *
     * @return list<array<string, mixed>>
     *
     * @throws SourceException
     */
    public function search(string $destinationId, int $count): array
    {
        $campaign = rawurlencode(mb_substr((string) config('lec.activities.campaign'), 0, 200));

        $body = $this->send(fn (PendingRequest $request): Response => $request->post("/products/search?campaign-value={$campaign}", [
            'filtering' => ['destination' => $destinationId],
            'sorting' => ['sort' => 'TRAVELER_RATING', 'order' => 'DESCENDING'],
            'pagination' => ['start' => 1, 'count' => $count],
            'currency' => 'USD',
        ]));

        return self::listOf($body['products'] ?? null);
    }

    /**
     * @param  \Closure(PendingRequest): Response  $call
     * @return array<string, mixed>
     *
     * @throws SourceException
     */
    private function send(\Closure $call): array
    {
        $source = ImportSource::Viator;

        try {
            $response = $call($this->request());
        } catch (RequestException $exception) {
            throw $exception->response->status() === 401
                ? new SourceException('Viator refused the API key.')
                : SourceException::badResponse($source, "HTTP {$exception->response->status()}");
        } catch (ConnectionException $exception) {
            throw new SourceException("{$source->label()} could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw SourceException::badResponse($source, 'not a valid JSON answer');
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function request(): PendingRequest
    {
        return $this->http->client()
            ->baseUrl(rtrim((string) config('lec.activities.viator.base_url'), '/'))
            ->replaceHeaders([
                'exp-api-key' => (string) config('lec.activities.viator.key'),
                'Accept' => 'application/json;version=2.0',
                'Accept-Language' => 'en-US',
            ])
            ->retry(
                2,
                fn (int $attempt, Throwable $exception): int => self::retryAfterMilliseconds($exception),
                fn (Throwable $exception): bool => $exception instanceof RequestException && $exception->response->status() === 429,
            );
    }

    private static function retryAfterMilliseconds(Throwable $exception): int
    {
        $header = $exception instanceof RequestException ? $exception->response->header('Retry-After') : '';

        return min(self::MAX_RETRY_AFTER_SECONDS, is_numeric($header) ? max(1, (int) $header) : self::DEFAULT_RETRY_AFTER_SECONDS) * 1000;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listOf(mixed $items): array
    {
        /** @var list<array<string, mixed>> */
        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }
}
