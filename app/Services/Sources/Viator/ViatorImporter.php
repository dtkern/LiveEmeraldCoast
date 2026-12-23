<?php

declare(strict_types=1);

namespace App\Services\Sources\Viator;

use App\Contracts\Importer;
use App\Data\ActivityData;
use App\Data\ImportResult;
use App\Enums\ActivitySource;
use App\Enums\ImportSource;
use App\Repositories\TownRepository;
use App\Services\Activities\ActivitySync;
use App\Support\Distance;

/**
 * The best-rated Viator products of each configured coast destination,
 * once a day (`lec.activities.areas`, `per_destination` each). Each is
 * stored only as long as the next run confirms it; its page links to
 * Viator through the product's own URL.
 */
final readonly class ViatorImporter implements Importer
{
    /** The widest picture taken: the cards and pages show at most this. */
    public const int MAX_IMAGE_WIDTH = 800;

    public function __construct(
        private ViatorClient $client,
        private ActivitySync $sync,
        private TownRepository $towns,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::Viator;
    }

    public function import(): ImportResult
    {
        $destinations = $this->client->destinations();
        $count = (int) config('lec.activities.per_destination');
        $activities = [];
        $warnings = [];

        /** @var list<array{viator: string, town: string}> $areas */
        $areas = config('lec.activities.areas');

        foreach ($areas as $area) {
            $destination = $this->destinationFor($destinations, $area['viator'], $area['town']);

            if ($destination === null) {
                $warnings[] = "No Viator destination named {$area['viator']}.";

                continue;
            }

            foreach ($this->client->search($destination, $count) as $product) {
                $data = self::map($product, $area['town']);

                if ($data !== null) {
                    $activities[] = $data;
                }
            }
        }

        return $this->sync->sync(ActivitySource::Viator, $activities, $warnings);
    }

    /**
     * The id of the destination with this exact name; when several share
     * it, the one whose center is closest to the town.
     *
     * @param  list<array<string, mixed>>  $destinations
     */
    private function destinationFor(array $destinations, string $name, string $townSlug): ?string
    {
        $named = array_values(array_filter($destinations, fn (array $d): bool => ($d['name'] ?? null) === $name && isset($d['destinationId'])));

        if (count($named) > 1 && ($town = $this->towns->findBySlug($townSlug)) !== null) {
            $miles = fn (array $d): float => is_numeric(data_get($d, 'center.latitude')) && is_numeric(data_get($d, 'center.longitude'))
                ? Distance::miles((float) $town->latitude, (float) $town->longitude, (float) data_get($d, 'center.latitude'), (float) data_get($d, 'center.longitude'))
                : INF;
            usort($named, fn (array $a, array $b): int => $miles($a) <=> $miles($b));
        }

        $id = $named[0]['destinationId'] ?? null;

        return is_int($id) || is_string($id) ? (string) $id : null;
    }

    /**
     * One /products/search product, or null without a code, title or URL.
     *
     * @param  array<string, mixed>  $product
     */
    public static function map(array $product, string $townSlug): ?ActivityData
    {
        $code = $product['productCode'] ?? null;
        $title = $product['title'] ?? null;
        $url = $product['productUrl'] ?? null;

        if (! is_string($code) || ! is_string($title) || ! is_string($url)) {
            return null;
        }

        $rating = data_get($product, 'reviews.combinedAverageRating');
        $price = data_get($product, 'pricing.summary.fromPrice');
        $currency = data_get($product, 'pricing.currency');

        return new ActivityData(
            externalId: $code,
            title: $title,
            summary: is_string($product['description'] ?? null) ? $product['description'] : null,
            imageUrl: self::image((array) ($product['images'] ?? [])),
            rating: is_numeric($rating) ? round((float) $rating, 1) : null,
            reviewCount: (int) data_get($product, 'reviews.totalReviews', 0),
            priceFrom: is_numeric($price) ? (float) $price : null,
            currency: is_string($currency) && strlen($currency) === 3 ? $currency : 'USD',
            durationMinutes: self::minutes((array) ($product['duration'] ?? [])),
            bookingUrl: $url,
            townSlug: $townSlug,
        );
    }

    /**
     * The cover picture's widest variant up to MAX_IMAGE_WIDTH.
     *
     * @param  array<mixed>  $images
     */
    private static function image(array $images): ?string
    {
        $images = array_values(array_filter($images, 'is_array'));
        $cover = collect($images)->first(fn (array $image): bool => ($image['isCover'] ?? false) === true) ?? ($images[0] ?? null);
        $variants = collect(is_array($cover) ? (array) ($cover['variants'] ?? []) : [])
            ->filter(fn (mixed $v): bool => is_array($v) && is_string($v['url'] ?? null) && (int) ($v['width'] ?? 0) <= self::MAX_IMAGE_WIDTH)
            ->sortByDesc(fn (array $v): int => (int) ($v['width'] ?? 0));

        $url = $variants->first()['url'] ?? null;

        return is_string($url) ? $url : null;
    }

    /**
     * A fixed duration, or the start of a variable one.
     *
     * @param  array<string, mixed>  $duration
     */
    private static function minutes(array $duration): ?int
    {
        $minutes = $duration['fixedDurationInMinutes'] ?? $duration['variableDurationFromMinutes'] ?? null;

        return is_numeric($minutes) ? (int) $minutes : null;
    }
}
