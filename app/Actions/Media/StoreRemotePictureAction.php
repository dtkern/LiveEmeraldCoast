<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Enums\MediaSource;
use App\Exceptions\SourceException;
use App\Models\Media;
use App\Services\Media\MediaUploader;
use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;

/**
 * Downloads a picture from an outside source into the library, through the
 * same pipeline as an upload (MediaUploader: WebP, variants). Refuses an
 * answer that is not an image or is over 12 MB. Texts are cut to their
 * columns; a credit URL too long for its column is left out.
 */
final readonly class StoreRemotePictureAction
{
    public function __construct(
        private SourceHttp $http,
        private MediaUploader $uploader,
    ) {}

    /**
     * @throws SourceException
     */
    public function execute(string $url, MediaSource $source, ?string $license, ?string $credit, ?string $creditUrl, string $alt): Media
    {
        try {
            $response = $this->http->client()->withHeaders(['Accept' => 'image/*'])->get($url)->throw();
        } catch (RequestException $exception) {
            throw new SourceException("The picture {$url} could not be downloaded (HTTP {$exception->response->status()}).", previous: $exception);
        } catch (ConnectionException $exception) {
            throw new SourceException("The picture {$url} could not be downloaded: {$exception->getMessage()}", previous: $exception);
        }

        $body = $response->body();

        if (strlen($body) > MediaUploader::MAX_MEGABYTES * 1024 * 1024) {
            throw new SourceException("The picture {$url} is larger than 12 MB.");
        }

        if (! str_starts_with(strtolower((string) $response->header('Content-Type')), 'image/')) {
            throw new SourceException("The picture {$url} is not an image.");
        }

        try {
            return $this->uploader->store($body, $source, mb_substr($alt, 0, 200), $credit === null ? null : mb_substr($credit, 0, 200), $license === null ? null : mb_substr($license, 0, 100), $creditUrl !== null && strlen($creditUrl) <= 255 ? $creditUrl : null);
        } catch (ValidationException) {
            throw new SourceException("The picture {$url} is not an image.");
        }
    }
}
