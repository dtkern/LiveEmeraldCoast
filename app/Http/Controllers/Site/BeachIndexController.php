<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\Beach;
use App\Repositories\AreaRepository;
use App\Repositories\BeachRepository;
use App\Services\Conditions\BeachConditionsService;
use App\Services\Location\CurrentTown;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\Distance;
use Illuminate\Contracts\View\View;

/**
 * Every visible beach on one map, then grouped by area in the owner's area
 * order (a beach whose town is in two areas is listed in both), each with
 * its town, its distance from the visitor's town and today's rip current risk.
 */
final readonly class BeachIndexController
{
    public function __construct(
        private BeachRepository $beaches,
        private AreaRepository $areas,
        private BeachConditionsService $conditions,
        private CurrentTown $currentTown,
        private SeoMetaBuilder $seo,
    ) {}

    public function __invoke(): View
    {
        $beaches = $this->beaches->visible();
        $town = $this->currentTown->town();
        $listed = [];
        $groups = [];

        $rips = $this->conditions->ripTodayFor($beaches);
        $rows = $beaches->mapWithKeys(fn (Beach $beach): array => [$beach->id => [
            'beach' => $beach,
            'miles' => $town === null ? null : Distance::label(Distance::miles((float) $town->latitude, (float) $town->longitude, (float) $beach->latitude, (float) $beach->longitude)),
            'rip' => $rips[$beach->id] ?? null,
        ]]);

        foreach ($this->areas->ordered() as $area) {
            $townIds = $area->towns->modelKeys();
            $inArea = $rows->filter(fn (array $row): bool => in_array($row['beach']->town_id, $townIds, true))->values()->all();

            if ($inArea !== []) {
                $groups[] = ['slug' => $area->slug, 'name' => $area->name, 'rows' => $inArea];
                array_push($listed, ...array_map(fn (array $row): int => $row['beach']->id, $inArea));
            }
        }

        $others = $rows->reject(fn (array $row): bool => in_array($row['beach']->id, $listed, true))->values()->all();

        if ($others !== []) {
            $groups[] = ['slug' => 'other', 'name' => 'More beaches', 'rows' => $others];
        }

        return view('site.beaches.index', [
            'groups' => $groups,
            'seo' => $this->seo->forBeaches(),
        ]);
    }
}
