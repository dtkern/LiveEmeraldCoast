<?php

declare(strict_types=1);

namespace App\Services\Sources\Wikimedia;

use App\Data\CommonsImage;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use App\Services\Sources\SourceHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/**
 * Wikidata and Wikimedia Commons (free, no key): an entity's picture
 * (property P18) and a Commons file's 1600 px thumbnail, license, author
 * and description page.
 */
final readonly class WikimediaClient
{
    public const string ENTITY_URL = 'https://www.wikidata.org/wiki/Special:EntityData/%s.json';

    public const string COMMONS_API_URL = 'https://commons.wikimedia.org/w/api.php';

    public const int THUMB_WIDTH = 1600;

    public function __construct(private SourceHttp $http) {}

    /**
     * The Commons file name of the entity's picture, or null when it has none
     * (or Wikidata has no such entity).
     *
     * @throws SourceException
     */
    public function pictureFile(string $wikidataId): ?string
    {
        $response = $this->get(sprintf(self::ENTITY_URL, rawurlencode($wikidataId)), [], allowMissing: true);

        if ($response === null) {
            return null;
        }

        $entities = $response->json('entities');

        if (! is_array($entities) || $entities === []) {
            throw SourceException::badResponse(ImportSource::WikimediaPictures, "no entity in Wikidata's answer for {$wikidataId}");
        }

        $entity = reset($entities);
        $file = is_array($entity) ? data_get($entity, 'claims.P18.0.mainsnak.datavalue.value') : null;

        return is_string($file) && trim($file) !== '' ? trim($file) : null;
    }

    /**
     * The file's thumbnail and terms, or null when Commons has no such file.
     *
     * @throws SourceException
     */
    public function image(string $file): ?CommonsImage
    {
        $response = $this->get(self::COMMONS_API_URL, [
            'action' => 'query',
            'format' => 'json',
            'formatversion' => '2',
            'prop' => 'imageinfo',
            'iiprop' => 'url|extmetadata|mime|size',
            'iiurlwidth' => self::THUMB_WIDTH,
            'iiextmetadatafilter' => 'LicenseShortName|Artist|Attribution|UsageTerms|License|LicenseUrl|AttributionRequired|Credit',
            'titles' => "File:{$file}",
        ]);

        $info = $response?->json('query.pages.0.imageinfo.0');

        if (! is_array($info)) {
            return null;
        }

        $thumb = $info['thumburl'] ?? $info['url'] ?? null;
        $page = $info['descriptionurl'] ?? null;

        if (! is_string($thumb) || ! is_string($page)) {
            return null;
        }

        $license = data_get($info, 'extmetadata.LicenseShortName.value');
        $artist = self::author($info);

        return new CommonsImage(
            file: $file,
            thumbUrl: $thumb,
            pageUrl: $page,
            license: is_string($license) ? trim($license) : '',
            artist: $artist,
        );
    }

    /**
     * The author to credit: the file's Artist, else its Attribution line.
     * (Credit names where the file came from, not who made it.)
     *
     * @param  array<string, mixed>  $info
     */
    private static function author(array $info): string
    {
        foreach (['Artist', 'Attribution'] as $field) {
            $value = data_get($info, "extmetadata.{$field}.value");
            $text = is_string($value) ? self::plainText($value) : '';

            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /** An HTML fragment of Commons (the author) as one line of text. */
    private static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @param  array<string, int|string>  $query
     *
     * @throws SourceException
     */
    private function get(string $url, array $query, bool $allowMissing = false): ?Response
    {
        $source = ImportSource::WikimediaPictures;

        try {
            return $this->http->client()->get($url, $query)->throw();
        } catch (RequestException $exception) {
            if ($allowMissing && $exception->response->status() === 404) {
                return null;
            }

            throw SourceException::badResponse($source, "HTTP {$exception->response->status()}");
        } catch (ConnectionException $exception) {
            throw new SourceException("{$source->label()} could not be reached: {$exception->getMessage()}", previous: $exception);
        }
    }
}
