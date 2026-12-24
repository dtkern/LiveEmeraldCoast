<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\PublishStatus;
use App\Events\SiteContentChanged;
use App\Models\Post;
use App\Repositories\PostRepository;
use App\Services\Content\PageSanitizer;
use App\Support\SeoColumns;
use App\Support\Slug;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates a post (as a draft) or updates the given fields of one. The body
 * is sanitized, with outbound links marked sponsored on a sponsored post.
 * A publish date in the future schedules the post once it is published.
 */
final readonly class SavePostAction
{
    private const array FIELDS = [
        'title', 'slug', 'excerpt', 'cover_media_id', 'body_html', 'post_category_id', 'published_at', 'sponsored_by',
        ...SeoColumns::FIELDS,
    ];

    public function __construct(
        private PostRepository $posts,
        private PageSanitizer $sanitizer,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?Post $post, array $data): Post
    {
        $required = $post === null ? 'required' : 'sometimes';

        /** @var array<string, mixed> $validated */
        $validated = Validator::make(Arr::only($data, self::FIELDS), [
            'title' => [$required, 'string', 'max:160'],
            'slug' => ['bail', $required, 'string', 'max:140', 'regex:'.Slug::PATTERN, Rule::unique('posts', 'slug')->ignore($post?->id)],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'cover_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'body_html' => ['nullable', 'string', 'max:200000'],
            'post_category_id' => ['nullable', 'integer', 'exists:post_categories,id'],
            'published_at' => ['nullable', 'date'],
            'sponsored_by' => ['nullable', 'string', 'max:120'],
            ...SeoColumns::rules(),
        ], ['slug.regex' => Slug::MESSAGE, 'slug.unique' => 'Another post already uses this address.'])->validate();

        $attributes = $validated;

        if ($post === null || array_key_exists('body_html', $validated) || array_key_exists('sponsored_by', $validated)) {
            $sponsored = filled(array_key_exists('sponsored_by', $validated) ? $validated['sponsored_by'] : $post?->sponsored_by);
            $html = array_key_exists('body_html', $validated) ? $validated['body_html'] : $post?->body_html;
            $attributes['body_html'] = (string) $this->sanitizer->sanitizeHtml(is_string($html) ? $html : null, $sponsored, unsponsor: filled($post?->sponsored_by) && ! $sponsored);
        }

        if ($post?->status === PublishStatus::Published && array_key_exists('published_at', $validated) && $validated['published_at'] === null) {
            $attributes['published_at'] = $post->published_at ?? now();
        }

        if ($post !== null) {
            return tap($this->posts->update($post, $attributes), fn () => SiteContentChanged::dispatch());
        }

        return tap($this->posts->create([...$attributes, 'status' => PublishStatus::Draft]), fn () => SiteContentChanged::dispatch());
    }
}
