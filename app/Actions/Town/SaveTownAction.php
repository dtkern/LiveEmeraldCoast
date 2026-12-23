<?php

declare(strict_types=1);

namespace App\Actions\Town;

use App\Enums\County;
use App\Events\SiteContentChanged;
use App\Models\Town;
use App\Repositories\TownRepository;
use App\Support\Slug;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates a town, or updates the given fields of one; `area_ids`, when
 * given, replaces its area memberships.
 */
final class SaveTownAction
{
    public const string WIKIDATA_MESSAGE = 'Enter a Wikidata id like Q1018553.';

    public function __construct(private readonly TownRepository $towns) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?Town $town, array $data): Town
    {
        $required = $town === null ? 'required' : 'sometimes';

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($data, [
            'name' => [$required, 'string', 'max:120'],
            'slug' => [$required, 'string', 'max:140', 'regex:'.Slug::PATTERN, Rule::unique('towns', 'slug')->ignore($town?->id)],
            'county' => [$required, Rule::enum(County::class)],
            'latitude' => [$required, 'numeric', 'between:-90,90'],
            'longitude' => [$required, 'numeric', 'between:-180,180'],
            'is_visible' => ['sometimes', 'boolean'],
            'wikidata' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^Q[1-9]\d*$/'],
            'area_ids' => ['sometimes', 'array'],
            'area_ids.*' => ['integer', Rule::exists('areas', 'id')],
        ], ['slug.regex' => Slug::MESSAGE, 'wikidata.regex' => self::WIKIDATA_MESSAGE])->validate();

        $saved = DB::transaction(function () use ($town, $validated): Town {
            $attributes = Arr::except($validated, ['area_ids']);
            $town = $town === null ? $this->towns->create($attributes) : $this->towns->update($town, $attributes);

            if (array_key_exists('area_ids', $validated)) {
                /** @var list<int> $areaIds */
                $areaIds = array_map(intval(...), $validated['area_ids']);
                $this->towns->syncAreas($town, $areaIds);
            }

            return $town;
        });

        SiteContentChanged::dispatch();

        return $saved;
    }
}
