<?php

declare(strict_types=1);

namespace App\Services\Places;

use App\Data\PlaceData;
use App\Enums\PlaceKind;
use App\Support\PlainText;
use App\Support\SafeLink;
use Illuminate\Support\Str;

/**
 * Reads an OpenStreetMap element's tags. The kind comes from `tourism`,
 * then `leisure`, then `amenity` (some motels also carry `amenity=inn`).
 * Apartments are left out: they mix condo resorts with long-term
 * apartment complexes, and the spec says vacation rentals have no open
 * source. So are places tagged as gone (`disused:`, `was:`, `abandoned:`,
 * or opening hours "closed").
 */
final class OsmTags
{
    /** @var array<string, array<string, PlaceKind>> */
    private const array KINDS = [
        'tourism' => [
            'hotel' => PlaceKind::Hotel,
            'motel' => PlaceKind::Motel,
            'guest_house' => PlaceKind::GuestHouse,
            'hostel' => PlaceKind::GuestHouse,
            'chalet' => PlaceKind::GuestHouse,
            'camp_site' => PlaceKind::Campground,
            'caravan_site' => PlaceKind::RvPark,
            'attraction' => PlaceKind::Attraction,
            'museum' => PlaceKind::Museum,
            'gallery' => PlaceKind::Gallery,
            'theme_park' => PlaceKind::ThemePark,
            'aquarium' => PlaceKind::Aquarium,
            'zoo' => PlaceKind::Zoo,
            'viewpoint' => PlaceKind::Viewpoint,
        ],
        'leisure' => [
            'water_park' => PlaceKind::WaterPark,
            'marina' => PlaceKind::Marina,
            'golf_course' => PlaceKind::GolfCourse,
            'miniature_golf' => PlaceKind::MiniGolf,
            'amusement_arcade' => PlaceKind::Arcade,
        ],
        'amenity' => [
            'restaurant' => PlaceKind::Restaurant,
            'fast_food' => PlaceKind::FastFood,
            'cafe' => PlaceKind::Cafe,
            'bar' => PlaceKind::Bar,
            'pub' => PlaceKind::Bar,
            'biergarten' => PlaceKind::Bar,
            'ice_cream' => PlaceKind::IceCream,
        ],
    ];

    private const array GONE_PREFIXES = ['disused:', 'was:', 'abandoned:'];

    /**
     * The OSM values of each key the Overpass query asks for.
     *
     * @return array<string, list<string>>
     */
    public static function queriedValues(): array
    {
        return array_map(fn (array $values): array => array_keys($values), self::KINDS);
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    public static function kindOf(array $tags): ?PlaceKind
    {
        if (($tags['tourism'] ?? null) === 'apartment' || self::isGone($tags)) {
            return null;
        }

        foreach (self::KINDS as $key => $values) {
            $value = $tags[$key] ?? null;

            if (is_string($value) && isset($values[$value])) {
                return $values[$value];
            }
        }

        return null;
    }

    /**
     * One Overpass element, or null without a name, a kind or a position.
     *
     * @param  array<string, mixed>  $element
     */
    public static function toData(array $element): ?PlaceData
    {
        /** @var array<string, mixed> $tags */
        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];
        $name = PlainText::line(self::string($tags['name'] ?? null), 160);
        $kind = self::kindOf($tags);
        $type = $element['type'] ?? null;
        $id = $element['id'] ?? null;
        $latitude = $element['lat'] ?? data_get($element, 'center.lat');
        $longitude = $element['lon'] ?? data_get($element, 'center.lon');

        if ($name === null || $kind === null || ! is_string($type) || ! is_int($id) || ! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        return new PlaceData(
            osmType: $type,
            osmId: $id,
            kind: $kind,
            name: $name,
            cuisine: self::cuisine($tags['cuisine'] ?? null),
            brand: PlainText::line(self::string($tags['brand'] ?? null), 120),
            address: self::address($tags),
            city: self::string($tags['addr:city'] ?? null),
            phone: PlainText::line(self::first($tags['phone'] ?? $tags['contact:phone'] ?? null), 40),
            website: self::website($tags['website'] ?? $tags['contact:website'] ?? null),
            openingHours: PlainText::line(self::string($tags['opening_hours'] ?? null), 255),
            wikidata: self::wikidata($tags['wikidata'] ?? null),
            latitude: (float) $latitude,
            longitude: (float) $longitude,
        );
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private static function isGone(array $tags): bool
    {
        if (($tags['opening_hours'] ?? null) === 'closed') {
            return true;
        }

        foreach (array_keys($tags) as $key) {
            if (Str::startsWith((string) $key, self::GONE_PREFIXES)) {
                return true;
            }
        }

        return false;
    }

    /**
     * "coffee_shop;seafood" → ["Coffee Shop", "Seafood"].
     *
     * @return list<string>|null
     */
    private static function cuisine(mixed $value): ?array
    {
        $value = self::string($value);

        if ($value === null) {
            return null;
        }

        $labels = [];

        foreach (explode(';', $value) as $part) {
            $label = Str::title(trim(str_replace('_', ' ', $part)));

            if ($label !== '' && mb_strlen($label) <= 60) {
                $labels[] = $label;
            }
        }

        $labels = array_values(array_unique($labels));

        return $labels === [] ? null : $labels;
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private static function address(array $tags): ?string
    {
        $street = self::string($tags['addr:street'] ?? null);

        if ($street === null) {
            return null;
        }

        return PlainText::line(trim((self::string($tags['addr:housenumber'] ?? null) ?? '').' '.$street), 255);
    }

    private static function website(mixed $value): ?string
    {
        $url = SafeLink::web(self::first($value));

        return $url !== null && mb_strlen($url) <= 500 ? $url : null;
    }

    private static function wikidata(mixed $value): ?string
    {
        $value = self::string($value);

        return $value !== null && preg_match('/^Q\d{1,18}$/', $value) === 1 ? $value : null;
    }

    /**
     * The first of `;`-separated values.
     */
    private static function first(mixed $value): ?string
    {
        $value = self::string($value);

        return $value === null ? null : self::string(explode(';', $value)[0]);
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
