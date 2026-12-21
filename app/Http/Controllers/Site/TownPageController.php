<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Contracts\ConditionsProvider;
use App\Data\PageContext;
use App\Repositories\PageRepository;
use App\Repositories\TownRepository;
use App\Services\Content\AutomaticSections;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\IntroSections;
use Illuminate\Contracts\View\View;

/**
 * A visible town: its hero (the intro page's, else the automatic one), the
 * published intro page's sections, then the automatic sections.
 */
final readonly class TownPageController
{
    public function __construct(
        private TownRepository $towns,
        private PageRepository $pages,
        private AutomaticSections $automatic,
        private SeoMetaBuilder $seo,
        private ConditionsProvider $conditions,
    ) {}

    public function __invoke(string $slug): View
    {
        $town = $this->towns->findVisibleBySlug($slug);

        abort_if($town === null, 404);

        $intro = $this->pages->findIntroFor($town);
        $sections = IntroSections::of($intro);

        return view('site.towns.show', [
            'town' => $town,
            'introHero' => $sections['hero'],
            'introSections' => $sections['rest'],
            'automaticSections' => $this->automatic->forTown($town),
            'context' => PageContext::forRequest($town)->sponsoredBy($sections['sponsored_by']),
            'sponsoredBy' => $sections['sponsored_by'],
            'seo' => $this->seo->forTown($town, $intro),
            'conditions' => $this->conditions->forTown($town),
        ]);
    }
}
