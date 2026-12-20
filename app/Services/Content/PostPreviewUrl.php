<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Models\Post;
use Illuminate\Support\Facades\URL;

/**
 * The owner's preview of a post in any status, signed like PagePreviewUrl.
 */
final class PostPreviewUrl
{
    public static function for(Post $post): string
    {
        return URL::temporarySignedRoute('posts.preview', now()->addMinutes(PagePreviewUrl::MINUTES), ['post' => $post->id]);
    }
}
