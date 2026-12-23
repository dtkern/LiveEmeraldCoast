<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a place is. OsmTags maps OpenStreetMap's tags to these; the value
 * is what the site stores.
 */
enum PlaceKind: string
{
    case Restaurant = 'restaurant';
    case FastFood = 'fast_food';
    case Cafe = 'cafe';
    case Bar = 'bar';
    case IceCream = 'ice_cream';
    case Hotel = 'hotel';
    case Motel = 'motel';
    case GuestHouse = 'guest_house';
    case Campground = 'campground';
    case RvPark = 'rv_park';
    case Attraction = 'attraction';
    case Museum = 'museum';
    case Gallery = 'gallery';
    case ThemePark = 'theme_park';
    case WaterPark = 'water_park';
    case Aquarium = 'aquarium';
    case Zoo = 'zoo';
    case Viewpoint = 'viewpoint';
    case Marina = 'marina';
    case GolfCourse = 'golf_course';
    case MiniGolf = 'mini_golf';
    case Arcade = 'arcade';

    public function label(): string
    {
        return match ($this) {
            self::Restaurant => 'Restaurant',
            self::FastFood => 'Fast food',
            self::Cafe => 'Café',
            self::Bar => 'Bar',
            self::IceCream => 'Ice cream',
            self::Hotel => 'Hotel',
            self::Motel => 'Motel',
            self::GuestHouse => 'Guest house',
            self::Campground => 'Campground',
            self::RvPark => 'RV park',
            self::Attraction => 'Attraction',
            self::Museum => 'Museum',
            self::Gallery => 'Gallery',
            self::ThemePark => 'Theme park',
            self::WaterPark => 'Water park',
            self::Aquarium => 'Aquarium',
            self::Zoo => 'Zoo',
            self::Viewpoint => 'Viewpoint',
            self::Marina => 'Marina',
            self::GolfCourse => 'Golf course',
            self::MiniGolf => 'Mini golf',
            self::Arcade => 'Arcade',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::FastFood => 'Fast food',
            self::IceCream => 'Ice cream',
            self::Gallery => 'Galleries',
            self::Viewpoint => 'Viewpoints',
            default => $this->label().'s',
        };
    }

    public function category(): PlaceCategory
    {
        return match ($this) {
            self::Restaurant, self::FastFood, self::Cafe, self::Bar, self::IceCream => PlaceCategory::Eat,
            self::Hotel, self::Motel, self::GuestHouse, self::Campground, self::RvPark => PlaceCategory::Stay,
            default => PlaceCategory::Do,
        };
    }

    /**
     * @return list<self>
     */
    public static function of(PlaceCategory $category): array
    {
        return array_values(array_filter(self::cases(), fn (self $kind): bool => $kind->category() === $category));
    }
}
