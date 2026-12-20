<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Data\PageContext;
use App\Repositories\AreaRepository;
use App\Repositories\PageRepository;
use App\Services\Content\AutomaticSections;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\IntroSections;
use Illuminate\Contracts\View\View;

/**
 * The list of areas, and an area page: its hero (the intro page's, else the
 * automatic one), the published intro page's sections, then the automatic
 * sections.
 */
final readonly class AreaPageController
{
    public function __construct(
        private AreaRepository $areas,
        private PageRepository $pages,
        private AutomaticSections $automatic,
        private SeoMetaBuilder $seo,
    ) {}

    public function index(): View
    {
        return view('site.areas.index', [
            'areas' => $this->areas->ordered(),
            'seo' => $this->seo->forAreas(),
        ]);
    }

    public function show(string $slug): View
    {
        $area = $this->areas->findBySlug($slug);

        abort_if($area === null, 404);

        $intro = $this->pages->findIntroFor($area);
        $sections = IntroSections::of($intro);

        return view('site.areas.show', [
            'area' => $area,
            'introHero' => $sections['hero'],
            'introSections' => $sections['rest'],
            'automaticSections' => $this->automatic->forArea($area),
            'context' => PageContext::forRequest($area)->sponsoredBy($sections['sponsored_by']),
            'sponsoredBy' => $sections['sponsored_by'],
            'seo' => $this->seo->forArea($area, $intro),
        ]);
    }
}
