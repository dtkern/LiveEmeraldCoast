<?php

declare(strict_types=1);

namespace App\Services\Sources\Osm;

use App\Contracts\Importer;
use App\Data\ImportResult;
use App\Data\PlaceData;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Services\Places\OsmTags;
use App\Services\Places\PlaceSync;
use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Every place to eat, to stay and to visit on the coast, from
 * OpenStreetMap through one Overpass query (free, no key; ODbL, credited
 * "© OpenStreetMap contributors"). Overpass answers 429 or 502–504 when it
 * is at capacity: the query is tried three times, 5 and 15 seconds apart,
 * and a busy answer fails the run rather than reading as empty.
 */
final readonly class OverpassPlacesImporter implements Importer
{
    /** @var list<int> */
    public const array RETRY_DELAYS_MILLISECONDS = [5000, 15000];

    public const int TIMEOUT_SECONDS = 180;

    private const array BUSY_STATUSES = [429, 502, 503, 504];

    public function __construct(
        private SourceHttp $http,
        private PlaceSync $sync,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::OsmPlaces;
    }

    public function import(): ImportResult
    {
        $places = [];

        foreach ($this->elements() as $element) {
            $data = is_array($element) ? OsmTags::toData($element) : null;

            if ($data instanceof PlaceData) {
                $places[] = $data;
            }
        }

        return $this->sync->sync($places);
    }

    /**
     * @return list<mixed>
     *
     * @throws SourceException
     */
    private function elements(): array
    {
        $source = $this->source();

        try {
            $response = $this->http->client()
                ->timeout(self::TIMEOUT_SECONDS)
                ->retry(self::RETRY_DELAYS_MILLISECONDS, when: self::isBusy(...))
                ->asForm()
                ->post((string) config('lec.places.overpass_url'), ['data' => (string) config('lec.places.query')]);
        } catch (RequestException $exception) {
            $status = $exception->response->status();

            throw SourceException::badResponse($source, in_array($status, self::BUSY_STATUSES, true)
                ? "Overpass is busy (HTTP {$status})."
                : "HTTP {$status}");
        } catch (ConnectionException $exception) {
            throw new SourceException("{$source->label()} could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        $elements = $response->json('elements');

        if (! is_array($elements)) {
            throw SourceException::badResponse($source, 'not a valid Overpass answer');
        }

        $remark = $response->json('remark');

        if (is_string($remark) && str_contains(strtolower($remark), 'runtime error')) {
            throw SourceException::badResponse($source, 'Overpass stopped early: '.trim($remark));
        }

        return array_values($elements);
    }

    private static function isBusy(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException && in_array($exception->response->status(), self::BUSY_STATUSES, true));
    }
}
