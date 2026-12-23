<?php

declare(strict_types=1);

namespace App\Services\Sources\Events;

use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Services\Sources\SourceHttp;
use App\Support\Geohash;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Sleep;

/**
 * Ticketmaster Discovery API v2 event search around the coast's center.
 * It pages through the results (the API serves at most the first 1000),
 * pausing between pages to stay under 2 requests a second.
 */
final readonly class TicketmasterClient
{
    public const string URL = 'https://app.ticketmaster.com/discovery/v2/events.json';

    public const int MAX_RESULTS = 1000;

    public function __construct(private SourceHttp $http) {}

    /**
     * @return list<array<string, mixed>>
     *
     * @throws SourceException
     */
    public function events(CarbonImmutable $from, CarbonImmutable $to): array
    {
        /** @var array{0: float, 1: float} $center */
        $center = config('lec.events.ticketmaster.center');
        $size = (int) config('lec.events.ticketmaster.page_size');
        $query = [
            'apikey' => (string) config('lec.events.ticketmaster.key'),
            'geoPoint' => Geohash::encode($center[0], $center[1], 9),
            'radius' => (string) (int) config('lec.events.ticketmaster.radius_miles'),
            'unit' => 'miles',
            'countryCode' => 'US',
            'sort' => 'date,asc',
            'size' => (string) $size,
            'startDateTime' => $from->utc()->format('Y-m-d\TH:i:s\Z'),
            'endDateTime' => $to->utc()->format('Y-m-d\TH:i:s\Z'),
        ];

        $events = [];

        for ($page = 0; ; $page++) {
            if ($page > 0) {
                Sleep::for((int) config('lec.events.ticketmaster.page_delay_ms'))->milliseconds();
            }

            $body = $this->page([...$query, 'page' => (string) $page]);
            /** @var list<array<string, mixed>> $found */
            $found = data_get($body, '_embedded.events', []);
            array_push($events, ...array_values(array_filter($found, 'is_array')));

            $number = (int) data_get($body, 'page.number', $page);
            $totalPages = (int) data_get($body, 'page.totalPages', 0);

            if ($number + 1 >= $totalPages || ($page + 1) * $size >= self::MAX_RESULTS) {
                return $events;
            }
        }
    }

    /**
     * @param  array<string, string>  $query  as sent: every value a string
     * @return array<string, mixed>
     */
    private function page(array $query): array
    {
        $source = ImportSource::Ticketmaster;

        try {
            $response = $this->http->client()->get(self::URL, $query);
        } catch (RequestException $exception) {
            throw match ($exception->response->status()) {
                401 => SourceException::badResponse($source, sprintf('the API key was refused (%s).', (string) ($exception->response->json('fault.faultstring') ?? 'no reason given'))),
                429 => SourceException::badResponse($source, 'the daily request quota is used up.'),
                default => SourceException::badResponse($source, "HTTP {$exception->response->status()}"),
            };
        } catch (ConnectionException $exception) {
            throw new SourceException("{$source->label()} could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw SourceException::badResponse($source, 'not a valid JSON answer');
        }

        return $body;
    }
}
