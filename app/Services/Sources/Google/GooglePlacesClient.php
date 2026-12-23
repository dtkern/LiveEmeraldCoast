<?php

declare(strict_types=1);

namespace App\Services\Sources\Google;

use App\Models\Place;
use App\Services\Budget\MonthlyBudget;
use App\Services\Settings\Settings;
use App\Services\Sources\SourceHttp;
use App\Support\SafeLink;
use Throwable;

/**
 * Google's live "open now" and rating for one place, on its page view only
 * (never in imports, lists or sections) and only while the owner's switch
 * is on, a key is set, the place has a Google place id and the month's
 * call budget allows. Nothing it answers is stored: Google's terms allow
 * keeping only the place id.
 */
final readonly class GooglePlacesClient
{
    public const string URL = 'https://places.googleapis.com/v1/places/%s';

    public const string FIELD_MASK = 'currentOpeningHours.openNow,rating,userRatingCount,googleMapsUri';

    public const string BUDGET_KEY = 'google_places';

    private const int TIMEOUT_SECONDS = 3;

    public function __construct(
        private SourceHttp $http,
        private Settings $settings,
        private MonthlyBudget $budget,
    ) {}

    /**
     * @return array{open_now: bool|null, rating: float|null, rating_count: int|null, url: string|null}|null
     */
    public function forPlace(Place $place): ?array
    {
        if (! $this->isOn() || blank($place->google_place_id)
            || ! $this->budget->take(self::BUDGET_KEY, (int) $this->settings->get('google_places.monthly_cap'))) {
            return null;
        }

        return $this->details((string) $place->google_place_id);
    }

    /** Whether the owner switched it on and a key is set. */
    public function isOn(): bool
    {
        return $this->settings->get('google_places.on') === true && filled(config('lec.places.google.key'));
    }

    /**
     * The place's live details, or null on any error.
     *
     * @return array{open_now: bool|null, rating: float|null, rating_count: int|null, url: string|null}|null
     */
    public function details(string $placeId): ?array
    {
        try {
            $response = $this->http->client()
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::TIMEOUT_SECONDS)
                ->retry(1)
                ->withHeaders([
                    'X-Goog-Api-Key' => (string) config('lec.places.google.key'),
                    'X-Goog-FieldMask' => self::FIELD_MASK,
                ])
                ->get(sprintf(self::URL, rawurlencode($placeId)));
        } catch (Throwable) {
            return null;
        }

        $body = $response->successful() ? $response->json() : null;

        if (! is_array($body)) {
            return null;
        }

        $openNow = data_get($body, 'currentOpeningHours.openNow');
        $rating = $body['rating'] ?? null;
        $count = $body['userRatingCount'] ?? null;

        return [
            'open_now' => is_bool($openNow) ? $openNow : null,
            'rating' => is_numeric($rating) ? (float) $rating : null,
            'rating_count' => is_numeric($count) ? (int) $count : null,
            'url' => SafeLink::web($body['googleMapsUri'] ?? null),
        ];
    }
}
