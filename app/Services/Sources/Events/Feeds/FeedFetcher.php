<?php

declare(strict_types=1);

namespace App\Services\Sources\Events\Feeds;

use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Fetches one page of a calendar feed through SourceHttp, turning HTTP and
 * connection failures into a SourceException that names the feed.
 */
final readonly class FeedFetcher
{
    public function __construct(private SourceHttp $http) {}

    /**
     * @param  array<string, string>|null  $query  null keeps the URL's own query string
     *
     * @throws SourceException
     */
    public function get(ImportSource $source, string $url, ?array $query = null, string $accept = '*/*'): string
    {
        try {
            return $this->http->client()->withHeaders(['Accept' => $accept])->get($url, $query)->body();
        } catch (RequestException $exception) {
            throw SourceException::badResponse($source, "HTTP {$exception->response->status()}");
        } catch (ConnectionException $exception) {
            throw new SourceException("{$source->label()} could not be reached: {$exception->getMessage()}", previous: $exception);
        }
    }
}
