<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Data\PageContext;
use App\Models\Page;
use App\Repositories\PageRepository;
use App\Services\Seo\SeoMetaBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * The home page, owner pages at /{slug} (published only) and the signed
 * preview of any page.
 */
final class PageController
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly SeoMetaBuilder $seo,
    ) {}

    public function home(): View
    {
        $page = $this->pages->home();

        abort_if($page === null || ! $page->isPublished(), 404);

        return $this->show($page, PageContext::forRequest());
    }

    public function custom(string $slug): View
    {
        $page = $this->pages->findPublishedBySlug($slug);

        abort_if($page === null, 404);

        return $this->show($page, PageContext::forRequest());
    }

    public function preview(Page $page): Response
    {
        $subject = $page->subject;

        return response($this->show($page, PageContext::forRequest($subject, isPreview: true)))
            ->header('X-Robots-Tag', 'noindex');
    }

    private function show(Page $page, PageContext $context): View
    {
        return view('site.page', [
            'page' => $page,
            'context' => $context->sponsoredBy($page->sponsored_by),
            'seo' => $this->seo->forPage($page, $context),
        ]);
    }
}
