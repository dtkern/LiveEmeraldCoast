<?php

declare(strict_types=1);

namespace App\Services\Ads;

use App\Data\PageContext;
use App\Enums\AdSlot;
use App\Models\Area;
use App\Models\HouseAd;
use App\Models\Town;
use App\Repositories\HouseAdRepository;
use App\Services\Location\CurrentTown;
use Carbon\CarbonImmutable;

/**
 * The sponsored card a slot shows today (a coast date) for a page: an area
 * page's area, else the areas of the page's town, else of the visitor's town
 * (CurrentTown, read per request); none of these: only ads for every area.
 */
final readonly class SponsoredCards
{
    public function __construct(private HouseAdRepository $ads) {}

    public function for(AdSlot $slot, PageContext $context): ?HouseAd
    {
        return $this->ads->pick($slot, $this->areaIds($context), self::today());
    }

    /**
     * The card of a slot for a town (a beach's town); no town: ads for every area only.
     */
    public function forTown(AdSlot $slot, ?Town $town): ?HouseAd
    {
        return $this->ads->pick($slot, $town === null ? [] : self::townAreaIds($town), self::today());
    }

    /**
     * The category sponsor of a category page (AdCategories keys): for the
     * page's area when one is shown, else the visitor's town's areas.
     *
     * @param  list<string>  $categories
     */
    public function forCategory(array $categories, ?Area $area): ?HouseAd
    {
        if ($area !== null) {
            $areaIds = [$area->id];
        } else {
            $town = app(CurrentTown::class)->town();
            $areaIds = $town === null ? [] : self::townAreaIds($town);
        }

        return $this->ads->pick(AdSlot::CategorySponsor, $areaIds, self::today(), $categories);
    }

    /**
     * @return list<int>
     */
    private function areaIds(PageContext $context): array
    {
        if ($context->town === null && $context->area !== null) {
            return [$context->area->id];
        }

        $town = $context->town ?? app(CurrentTown::class)->town();

        return $town === null ? [] : self::townAreaIds($town);
    }

    /**
     * @return list<int>
     */
    private static function townAreaIds(Town $town): array
    {
        return array_values($town->areas->map(fn (Area $area): int => $area->id)->all());
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('lec.display_timezone'))->startOfDay();
    }
}
