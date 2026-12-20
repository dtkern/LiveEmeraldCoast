<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Repositories\PostCategoryRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * Blog categories with at least one live post.
 */
final readonly class CategorySitemapSource implements SitemapSource
{
    public function __construct(private PostCategoryRepository $categories) {}

    public function entries(): iterable
    {
        foreach ($this->categories->withLivePosts() as $category) {
            $path = '/blog/category/'.$category->slug;

            if (SitemapRules::isListed($category, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), $category->updated_at);
            }
        }
    }
}
