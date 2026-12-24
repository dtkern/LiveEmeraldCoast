<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Models\Post;
use App\Repositories\PostCategoryRepository;
use App\Repositories\PostRepository;
use App\Services\Seo\SeoMetaBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * The blog: the list of published posts, a category's posts, a post, and
 * the signed preview of a post in any status.
 */
final readonly class BlogController
{
    public const int PER_PAGE = 12;

    public function __construct(
        private PostRepository $posts,
        private PostCategoryRepository $categories,
        private SeoMetaBuilder $seo,
    ) {}

    public function index(): View
    {
        $posts = $this->posts->publishedPaginated(null, self::PER_PAGE);

        abort_if($posts->currentPage() > 1 && $posts->isEmpty(), 404);

        return view('site.blog.index', [
            'posts' => $posts,
            'categories' => $this->categories->withLivePosts(),
            'seo' => $this->seo->forBlogIndex($posts->currentPage()),
        ]);
    }

    public function category(string $slug): View
    {
        $category = $this->categories->findBySlug($slug);

        abort_if($category === null, 404);

        $posts = $this->posts->publishedPaginated($category, self::PER_PAGE);

        abort_if($posts->currentPage() > 1 && $posts->isEmpty(), 404);

        return view('site.blog.category', [
            'category' => $category,
            'posts' => $posts,
            'seo' => $this->seo->forCategory($category, $posts->currentPage()),
        ]);
    }

    public function show(string $slug): View
    {
        $post = $this->posts->findPublishedBySlug($slug);

        abort_if($post === null, 404);

        return $this->post($post, isPreview: false);
    }

    public function preview(Post $post): Response
    {
        return response($this->post($post, isPreview: true))->header('X-Robots-Tag', 'noindex');
    }

    private function post(Post $post, bool $isPreview): View
    {
        return view('site.blog.show', [
            'post' => $post,
            'seo' => $this->seo->forPost($post, $isPreview),
        ]);
    }
}
