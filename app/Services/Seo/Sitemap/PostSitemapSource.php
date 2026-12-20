<?php

declare(strict_types=1);

namespace App\Services\Seo\Sitemap;

use App\Contracts\SitemapSource;
use App\Data\SitemapEntry;
use App\Repositories\PostRepository;
use App\Services\Seo\SeoMetaBuilder;

/**
 * The blog and its live posts (published, publish date come).
 */
final readonly class PostSitemapSource implements SitemapSource
{
    public function __construct(private PostRepository $posts) {}

    public function entries(): iterable
    {
        $posts = $this->posts->allLive();

        yield new SitemapEntry(SeoMetaBuilder::canonicalFor('/blog'), $posts->max('published_at'));

        foreach ($posts as $post) {
            $path = '/blog/'.$post->slug;

            if (SitemapRules::isListed($post, $path)) {
                yield new SitemapEntry(SeoMetaBuilder::canonicalFor($path), $post->updated_at);
            }
        }
    }
}
