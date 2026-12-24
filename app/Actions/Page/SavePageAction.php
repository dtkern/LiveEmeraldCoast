<?php

declare(strict_types=1);

namespace App\Actions\Page;

use App\Enums\PageKind;
use App\Enums\PublishStatus;
use App\Events\SiteContentChanged;
use App\Models\Page;
use App\Repositories\PageRepository;
use App\Services\Content\PageSanitizer;
use App\Support\SeoColumns;
use App\Support\Slug;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates a page (as a draft) or updates the given fields of one. The kind
 * is set on create and never changes. A custom page's slug must be well
 * formed, free and not an address the site uses (`lec.reserved_slugs`); the
 * home page's slug is always '' and an intro page has none. Sections are
 * sanitized (PageSanitizer), sponsored pages with sponsored link rels.
 */
final class SavePageAction
{
    public const string RESERVED_MESSAGE = 'This address is used by the site. Choose another.';

    private const array FIELDS = [
        'title', 'slug', 'sections', 'show_in_nav', 'nav_label', 'nav_position', 'sponsored_by', ...SeoColumns::FIELDS,
    ];

    public function __construct(
        private readonly PageRepository $pages,
        private readonly PageSanitizer $sanitizer,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?Page $page, array $data): Page
    {
        $kind = $page !== null ? $page->kind : PageKind::tryFrom(is_string($data['kind'] ?? null) ? $data['kind'] : '');

        if ($kind === null) {
            throw ValidationException::withMessages(['kind' => 'Choose the kind of page.']);
        }

        if ($page === null && $kind === PageKind::Home && $this->pages->home() !== null) {
            throw ValidationException::withMessages(['kind' => 'There is already a home page.']);
        }

        $required = $page === null ? 'required' : 'sometimes';

        /** @var array<string, mixed> $validated */
        $validated = Validator::make(Arr::only($data, self::FIELDS), [
            'title' => [$required, 'string', 'max:160'],
            'slug' => $kind === PageKind::Custom ? $this->slugRules($page, $required) : ['nullable'],
            'sections' => ['sometimes', 'nullable', 'array'],
            'show_in_nav' => ['sometimes', 'boolean'],
            'nav_label' => ['nullable', 'string', 'max:40'],
            'nav_position' => ['sometimes', 'integer', 'min:-32768', 'max:32767'],
            'sponsored_by' => ['nullable', 'string', 'max:120'],
            ...SeoColumns::rules(),
        ], ['slug.regex' => Slug::MESSAGE, 'slug.unique' => 'Another page already uses this address.'])->validate();

        $attributes = $validated;

        if ($kind !== PageKind::Custom) {
            $attributes['slug'] = $kind === PageKind::Home ? '' : null;
            $attributes['show_in_nav'] = false;
        }

        if ($page === null || array_key_exists('sections', $validated) || array_key_exists('sponsored_by', $validated)) {
            $sponsored = filled(array_key_exists('sponsored_by', $validated) ? $validated['sponsored_by'] : $page?->sponsored_by);
            $sections = array_key_exists('sections', $validated) ? $validated['sections'] : $page?->sections;
            $attributes['sections'] = $this->sanitizer->sanitize(is_array($sections) ? $sections : [], $sponsored, unsponsor: filled($page?->sponsored_by) && ! $sponsored);
        }

        if ($page !== null) {
            return tap($this->pages->update($page, $attributes), fn () => SiteContentChanged::dispatch());
        }

        return tap($this->pages->create([
            ...$attributes,
            'kind' => $kind,
            'status' => PublishStatus::Draft,
            ...($kind === PageKind::Intro ? Arr::only($data, ['subject_type', 'subject_id']) : []),
        ]), fn () => SiteContentChanged::dispatch());
    }

    /**
     * @return list<mixed>
     */
    private function slugRules(?Page $page, string $required): array
    {
        /** @var list<string> $reserved */
        $reserved = config('lec.reserved_slugs', []);

        return [
            'bail',
            $required,
            'string',
            function (string $attribute, mixed $value, Closure $fail) use ($reserved): void {
                if (in_array(strtolower((string) $value), $reserved, true)) {
                    $fail(self::RESERVED_MESSAGE);
                }
            },
            'max:140',
            'regex:'.Slug::PATTERN,
            Rule::unique('pages', 'slug')->ignore($page?->id),
        ];
    }
}
