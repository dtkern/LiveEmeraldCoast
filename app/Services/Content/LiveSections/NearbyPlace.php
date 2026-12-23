<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Data\PageContext;
use App\Models\Area;
use App\Models\Town;
use App\Repositories\TownRepository;
use App\Services\Location\CurrentTown;

/**
 * Where the nearby sections measure from: the page's beach, else its town,
 * else (an area page) no point but the area's towns; with none of those,
 * the visitor's town. Also the towns around the page and the area its
 * "See all" link opens, and the town itself (none on an area page).
 */
final readonly class NearbyPlace
{
    /**
     * @param  array{0: float, 1: float}|null  $origin
     * @param  list<int>  $townIds  the page's town and the towns sharing an area with it, or the area's towns
     */
    public function __construct(
        public ?array $origin,
        public array $townIds,
        public ?Area $area,
        public ?Town $town = null,
    ) {}

    public static function of(PageContext $context, TownRepository $towns): self
    {
        if ($context->town === null && $context->beach === null && $context->area !== null) {
            return new self(null, $towns->visibleIdsInArea($context->area), $context->area);
        }

        $town = $context->beach !== null ? $context->beach->town : ($context->town ?? app(CurrentTown::class)->town());   // scoped per request

        if (! $town instanceof Town) {
            return new self(null, [], null);
        }

        $origin = $context->beach !== null
            ? [(float) $context->beach->latitude, (float) $context->beach->longitude]
            : [(float) $town->latitude, (float) $town->longitude];

        return new self($origin, $towns->visibleIdsNear($town), $context->area ?? $town->areas->first(), $town);
    }
}
