<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Contracts\ConditionsProvider;
use App\Data\PageContext;
use App\Repositories\BeachRepository;
use App\Repositories\PageRepository;
use App\Services\Content\AutomaticSections;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\IntroSections;
use Illuminate\Contracts\View\View;

/**
 * A visible beach: its hero (the intro page's, else the automatic one), the
 * published intro page's sections, then the automatic sections (conditions,
 * access map, nearby beaches, towns). A hidden or unknown beach is a 404,
 * which lets a merged beach's redirect answer.
 */
final readonly class BeachPageController
{
    public function __construct(
        private BeachRepository $beaches,
        private PageRepository $pages,
        private AutomaticSections $automatic,
        private SeoMetaBuilder $seo,
        private ConditionsProvider $conditions,
    ) {}

    public function __invoke(string $slug): View
    {
        $beach = $this->beaches->findVisibleBySlug($slug);

        abort_if($beach === null, 404);

        $intro = $this->pages->findIntroFor($beach);
        $sections = IntroSections::of($intro);

        return view('site.beaches.show', [
            'beach' => $beach,
            'introHero' => $sections['hero'],
            'introSections' => $sections['rest'],
            'automaticSections' => $this->automatic->forBeach($beach),
            'context' => PageContext::forRequest($beach)->sponsoredBy($sections['sponsored_by']),
            'sponsoredBy' => $sections['sponsored_by'],
            'seo' => $this->seo->forBeach($beach, $intro),
            'conditions' => $this->conditions->forBeach($beach),
        ]);
    }
}
