<?php

declare(strict_types=1);

namespace App\Actions\PostCategory;

use App\Events\SiteContentChanged;
use App\Models\PostCategory;
use App\Repositories\PostCategoryRepository;
use App\Support\SeoColumns;
use App\Support\Slug;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates or updates a blog category.
 */
final readonly class SavePostCategoryAction
{
    private const array FIELDS = ['name', 'slug', 'description', ...SeoColumns::FIELDS];

    public function __construct(private PostCategoryRepository $categories) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?PostCategory $category, array $data): PostCategory
    {
        $required = $category === null ? 'required' : 'sometimes';

        /** @var array<string, mixed> $validated */
        $validated = Validator::make(Arr::only($data, self::FIELDS), [
            'name' => [$required, 'string', 'max:80'],
            'slug' => ['bail', $required, 'string', 'max:140', 'regex:'.Slug::PATTERN, Rule::unique('post_categories', 'slug')->ignore($category?->id)],
            'description' => ['nullable', 'string', 'max:300'],
            ...SeoColumns::rules(),
        ], ['slug.regex' => Slug::MESSAGE, 'slug.unique' => 'Another category already uses this address.'])->validate();

        return tap($category === null
            ? $this->categories->create($validated)
            : $this->categories->update($category, $validated), fn () => SiteContentChanged::dispatch());
    }
}
