<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Enums\PlaceCategory;
use App\Repositories\ActivityRepository;
use App\Repositories\PlaceRepository;
use App\Repositories\TownRepository;
use App\Services\Affiliates\AffiliateLinks;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

/**
 * Things to do around the page: the partners' activities in the page's
 * towns first, best rated, then OpenStreetMap's attractions by distance
 * (on an area page, the area's by name), up to the limit, and the
 * switched-on tours partner's link for the page's town. Shows a line when
 * there are none.
 */
final readonly class ThingsToDoNearbySection implements LiveSection
{
    public const int MIN_LIMIT = 3;

    public const int MAX_LIMIT = 12;

    public const int DEFAULT_LIMIT = 6;

    public function __construct(
        private ActivityRepository $activities,
        private PlaceRepository $places,
        private TownRepository $towns,
        private AffiliateLinks $affiliateLinks,
    ) {}

    public function type(): string
    {
        return 'things_to_do_nearby';
    }

    public function label(): string
    {
        return 'Things to do nearby';
    }

    public function variants(): array
    {
        return ['cards'];
    }

    public function fields(): array
    {
        return ['limit'];
    }

    public function formSchema(): array
    {
        return [
            TextInput::make('limit')
                ->label('How many')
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

        $activities = $near->townIds === [] ? new Collection : $this->activities->bestRated($near->townIds, null, $limit);
        $left = $limit - $activities->count();

        $places = match (true) {
            $left <= 0 => new Collection,
            $near->origin !== null => $this->places->nearby($near->origin[0], $near->origin[1], PlaceCategory::Do, (float) config('lec.places.nearby_miles'), $left),
            $near->townIds !== [] => $this->places->listedInTowns(PlaceCategory::Do, $near->townIds, $left),
            default => new Collection,
        };

        return view("site.sections.things_to_do_nearby.{$variant}", [
            'activities' => $activities,
            'places' => $places,
            'toursLink' => $near->town === null ? null : $this->affiliateLinks->forTown($near->town),
            'allUrl' => route('activities.index', $near->area === null ? ['area' => 'all'] : ['area' => $near->area->slug]),
        ]);
    }

    public static function limit(mixed $value): int
    {
        return is_numeric($value) ? max(self::MIN_LIMIT, min(self::MAX_LIMIT, (int) $value)) : self::DEFAULT_LIMIT;
    }
}
