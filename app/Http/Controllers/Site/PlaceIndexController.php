<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Enums\PlaceCategory;
use App\Enums\PlaceKind;
use App\Models\Area;
use App\Repositories\AreaRepository;
use App\Repositories\PlaceRepository;
use App\Services\Ads\SponsoredCards;
use App\Services\Location\CurrentTown;
use App\Services\Seo\SeoMetaBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * `/eat` and `/stay`: the listed places of the category in one area
 * (`?area=`), or in every area (`?area=all`), optionally of one kind
 * (`?kind=`), 24 a page, nearest the visitor's town first. Without a known
 * area it is the visitor's town's first area, else every area. The
 * category's sponsor (SponsoredCards::forCategory) sits under the chips.
 */
final readonly class PlaceIndexController
{
    public const int PER_PAGE = 24;

    public function __construct(
        private PlaceRepository $places,
        private AreaRepository $areas,
        private CurrentTown $currentTown,
        private SeoMetaBuilder $seo,
        private SponsoredCards $sponsoredCards,
    ) {}

    public function __invoke(Request $request, string $category): View
    {
        $category = PlaceCategory::from($category);
        $areas = $this->areas->ordered();
        $asked = $request->query('area');
        $all = $asked === 'all';
        $area = is_string($asked) && ! $all ? $areas->firstWhere('slug', $asked) : null;
        $chosen = $all || $area !== null;
        $town = $this->currentTown->town();

        if (! $chosen) {
            $area = $town === null ? null : $areas->first(fn (Area $candidate): bool => $candidate->towns->contains('id', $town->id));
        }

        $askedKind = $request->query('kind');
        $kind = is_string($askedKind) ? PlaceKind::tryFrom($askedKind) : null;
        $kind = $kind?->category() === $category ? $kind : null;
        $townIds = $area?->towns->modelKeys();

        $places = $this->places->paginateListed($category, $townIds, $kind, $town, self::PER_PAGE)->withQueryString();

        return view('site.places.index', [
            'category' => $category,
            'routeName' => $request->route()?->getName() ?? 'places.eat',
            'areas' => $areas,
            'area' => $area,
            'kind' => $kind,
            'kinds' => array_map(fn (string $value): PlaceKind => PlaceKind::from($value), array_keys($this->places->listedKindCounts($category, $townIds))),
            'places' => $places,
            'sponsor' => $this->sponsoredCards->forCategory([$category->value], $area),
            'seo' => $this->seo->forPlaces($category, $area, $places->currentPage(), $chosen),
        ]);
    }
}
