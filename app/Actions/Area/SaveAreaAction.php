<?php

declare(strict_types=1);

namespace App\Actions\Area;

use App\Events\SiteContentChanged;
use App\Models\Area;
use App\Repositories\AreaRepository;
use App\Repositories\BeachRepository;
use App\Support\Slug;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates an area, or updates the given fields of one; `town_ids`, when
 * given, replaces its towns. `newsletter_beach_id` (the newsletter's
 * outlook beach) must be a visible beach of the area's towns, as saved.
 */
final class SaveAreaAction
{
    public function __construct(
        private readonly AreaRepository $areas,
        private readonly BeachRepository $beaches,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?Area $area, array $data): Area
    {
        $required = $area === null ? 'required' : 'sometimes';

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($data, [
            'name' => [$required, 'string', 'max:120'],
            'slug' => [$required, 'string', 'max:140', 'regex:'.Slug::PATTERN, Rule::unique('areas', 'slug')->ignore($area?->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'town_ids' => ['sometimes', 'array'],
            'town_ids.*' => ['integer', Rule::exists('towns', 'id')],
            'newsletter_beach_id' => ['sometimes', 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($area, $data): void {
                $townIds = is_array($data['town_ids'] ?? null)
                    ? array_values(array_map(intval(...), $data['town_ids']))
                    : ($area === null ? [] : $this->areas->townIdsOf($area));

                if (! $this->beaches->visibleInTowns($townIds, 500)->contains('id', (int) $value)) {
                    $fail('Choose a beach in one of this area\'s towns.');
                }
            }],
        ], ['slug.regex' => Slug::MESSAGE])->validate();

        $saved = DB::transaction(function () use ($area, $validated): Area {
            $attributes = Arr::except($validated, ['town_ids']);
            $area = $area === null ? $this->areas->create($attributes) : $this->areas->update($area, $attributes);

            if (array_key_exists('town_ids', $validated)) {
                /** @var list<int> $townIds */
                $townIds = array_map(intval(...), $validated['town_ids']);
                $this->areas->syncTowns($area, $townIds);
            }

            return $area;
        });

        SiteContentChanged::dispatch();

        return $saved;
    }
}
