<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\PublishStatus;
use App\Models\Post;
use App\Repositories\PostRepository;

/**
 * Publishes a post now, or on its publish date when that is in the future.
 */
final readonly class PublishPostAction
{
    public function __construct(private PostRepository $posts) {}

    public function execute(Post $post): Post
    {
        return $this->posts->update($post, [
            'status' => PublishStatus::Published,
            'published_at' => $post->published_at ?? now(),
        ]);
    }
}
