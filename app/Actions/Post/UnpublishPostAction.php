<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\PublishStatus;
use App\Events\SiteContentChanged;
use App\Models\Post;
use App\Repositories\PostRepository;

/**
 * Takes a post off the site (or cancels its schedule); it stays a draft.
 */
final readonly class UnpublishPostAction
{
    public function __construct(private PostRepository $posts) {}

    public function execute(Post $post): Post
    {
        return tap($this->posts->update($post, ['status' => PublishStatus::Draft]), fn () => SiteContentChanged::dispatch());
    }
}
