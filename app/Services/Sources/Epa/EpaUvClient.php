<?php

declare(strict_types=1);

namespace App\Services\Sources\Epa;

use App\Exceptions\SourceException;
use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * The EPA Envirofacts daily UV index forecast by ZIP code.
 */
final readonly class EpaUvClient
{
    public const string URL = 'https://data.epa.gov/dmapservice/getEnvirofactsUVDAILY/ZIP/%s/JSON';

    public function __construct(private SourceHttp $http) {}

    /**
     * @return array{UV_INDEX: string, DATE: string}
     */
    public function daily(string $zip): array
    {
        try {
            $body = $this->http->client()->get(sprintf(self::URL, rawurlencode($zip)))->json();
        } catch (RequestException $exception) {
            $error = $exception->response->json('error');

            throw new SourceException(is_string($error) ? "EPA: {$error}" : "EPA HTTP {$exception->response->status()}", previous: $exception);
        } catch (ConnectionException $exception) {
            throw new SourceException("EPA could not be reached: {$exception->getMessage()}", previous: $exception);
        }

        if (is_array($body) && is_string($body['error'] ?? null)) {
            throw new SourceException("EPA: {$body['error']}");
        }

        $row = is_array($body) ? ($body[0] ?? null) : null;

        if (! is_array($row) || ! is_numeric($row['UV_INDEX'] ?? null) || ! is_string($row['DATE'] ?? null)) {
            throw new SourceException('EPA returned no UV forecast.');
        }

        return ['UV_INDEX' => (string) $row['UV_INDEX'], 'DATE' => $row['DATE']];
    }
}
