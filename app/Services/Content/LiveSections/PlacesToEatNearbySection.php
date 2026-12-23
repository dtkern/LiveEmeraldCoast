<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Enums\PlaceCategory;
use App\Repositories\PlaceRepository;
use App\Repositories\TownRepository;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

/**
 * The listed places to eat within `lec.places.nearby_miles` of the page's
 * beach or town, nearest first; on an area page, the area's by name.
 * Renders nothing when there are none.
 */
final readonly class PlacesToEatNearbySection implements LiveSection
{
    public const int MIN_LIMIT = 3;

    public const int MAX_LIMIT = 12;

    public const int DEFAULT_LIMIT = 6;

    public function __construct(
        private PlaceRepository $places,
        private TownRepository $towns,
    ) {}

    public function type(): string
    {
        return 'places_to_eat_nearby';
    }

    public function label(): string
    {
        return 'Places to eat nearby';
    }

    public function variants(): array
    {
        return ['cards', 'list'];
    }

    public function fields(): array
    {
        return ['limit'];
    }

    public function formSchema(): array
    {
        return [
            TextInput::make('limit')
                ->label('How many places')
                ->numeric()
                ->integer()
                ->minValue(self::MIN_LIMIT)
                ->maxValue(self::MAX_LIMIT)
                ->placeholder((string) self::DEFAULT_LIMIT),
        ];
    }

    public function render(array $data, string $variant, PageContext $context): View
    {
        $limit = self::limit($data['limit'] ?? null);
        $near = NearbyPlace::of($context, $this->towns);

        $places = match (true) {
            $near->origin !== null => $this->places->nearby($near->origin[0], $near->origin[1], PlaceCategory::Eat, (float) config('lec.places.nearby_miles'), $limit),
            $near->townIds !== [] => $this->places->listedInTowns(PlaceCategory::Eat, $near->townIds, $limit),
            default => new Collection,
        };

        return view("site.sections.places_to_eat_nearby.{$variant}", [
            'places' => $places,
            'allUrl' => route('places.eat', $near->area === null ? ['area' => 'all'] : ['area' => $near->area->slug]),
        ]);
    }

    public static function limit(mixed $value): int
    {
        return is_numeric($value) ? max(self::MIN_LIMIT, min(self::MAX_LIMIT, (int) $value)) : self::DEFAULT_LIMIT;
    }
}
