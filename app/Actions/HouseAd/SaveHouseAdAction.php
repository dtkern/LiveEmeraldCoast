<?php

declare(strict_types=1);

namespace App\Actions\HouseAd;

use App\Enums\AdSlot;
use App\Events\SiteContentChanged;
use App\Models\HouseAd;
use App\Repositories\HouseAdRepository;
use App\Support\AdCategories;
use App\Support\SafeLink;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates an own ad or updates the given fields of one. The whole ad is
 * validated with the given fields over its current ones, so a change of one
 * date is checked against the other. The link is an http(s) address only;
 * categories are AdCategories keys (none: every category page).
 */
final readonly class SaveHouseAdAction
{
    public const string URL_MESSAGE = 'The link must start with http:// or https://.';

    public const string CATEGORY_MESSAGE = 'Pick categories from the list.';

    private const array FIELDS = [
        'name', 'headline', 'body', 'button_label', 'url', 'media_id', 'slots', 'area_ids', 'categories', 'starts_on', 'ends_on', 'is_active',
    ];

    public function __construct(private HouseAdRepository $ads) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?HouseAd $ad, array $data): HouseAd
    {
        $input = [...self::current($ad), ...Arr::only($data, self::FIELDS)];

        foreach (['name', 'headline', 'body', 'button_label', 'url'] as $text) {
            $input[$text] = is_string($input[$text] ?? null) ? trim($input[$text]) : ($input[$text] ?? null);
        }

        /** @var array{name: string, headline: string, body: string, button_label: string, url: string, media_id: int|string, slots: list<string>, area_ids?: list<int|string>|null, categories?: list<string>|null, starts_on?: string|null, ends_on?: string|null, is_active?: bool|int|string|null} $validated */
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'headline' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:140'],
            'button_label' => ['required', 'string', 'max:24'],
            'url' => ['required', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail): void {
                if (SafeLink::web($value) === null) {
                    $fail(self::URL_MESSAGE);
                }
            }],
            'media_id' => ['required', 'integer', 'exists:media,id'],
            'slots' => ['required', 'array', 'min:1'],
            'slots.*' => ['required', Rule::enum(AdSlot::class)],
            'area_ids' => ['nullable', 'array'],
            'area_ids.*' => ['integer', 'exists:areas,id'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['string', Rule::in(AdCategories::keys())],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['boolean'],
        ], [
            'slots.required' => 'Choose at least one slot.',
            'categories.*.in' => self::CATEGORY_MESSAGE,
            'categories.*.string' => self::CATEGORY_MESSAGE,
            'ends_on.after_or_equal' => 'The end date must be on or after the start date.',
        ])->validate();

        $attributes = [
            'name' => $validated['name'],
            'headline' => $validated['headline'],
            'body' => $validated['body'],
            'button_label' => $validated['button_label'],
            'url' => $validated['url'],
            'media_id' => (int) $validated['media_id'],
            'slots' => array_values(array_unique($validated['slots'])),
            'area_ids' => array_values(array_unique(array_map(intval(...), $validated['area_ids'] ?? []))),
            'categories' => array_values(array_unique($validated['categories'] ?? [])),
            'starts_on' => $validated['starts_on'] ?? null,
            'ends_on' => $validated['ends_on'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];

        $saved = $ad === null ? $this->ads->create($attributes) : $this->ads->update($ad, $attributes);

        SiteContentChanged::dispatch();

        return $saved;
    }

    /**
     * The ad's fields as the form sends them.
     *
     * @return array<string, mixed>
     */
    private static function current(?HouseAd $ad): array
    {
        if ($ad === null) {
            return [];
        }

        return [
            'name' => $ad->name,
            'headline' => $ad->headline,
            'body' => $ad->body,
            'button_label' => $ad->button_label,
            'url' => $ad->url,
            'media_id' => $ad->media_id,
            'slots' => $ad->slots->map(fn (AdSlot $slot): string => $slot->value)->all(),
            'area_ids' => $ad->area_ids,
            'categories' => $ad->categories,
            'starts_on' => $ad->starts_on?->toDateString(),
            'ends_on' => $ad->ends_on?->toDateString(),
            'is_active' => $ad->is_active,
        ];
    }
}
