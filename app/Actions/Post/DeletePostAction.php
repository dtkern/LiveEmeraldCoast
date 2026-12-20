<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Events\SiteContentChanged;
use App\Models\Post;
use App\Repositories\PostRepository;

final readonly class DeletePostAction
{
    public function __construct(private PostRepository $posts) {}

    public function execute(Post $post): void
    {
        $this->posts->delete($post);
        SiteContentChanged::dispatch();
    }
}
