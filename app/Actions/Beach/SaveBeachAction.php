<?php

declare(strict_types=1);

namespace App\Actions\Beach;

use App\Actions\Town\SaveTownAction;
use App\Enums\County;
use App\Events\SiteContentChanged;
use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates or changes a beach, links it to the nearest stations it has none
 * for and reassigns the access points (a new center, radius or keyword
 * moves them).
 */
final readonly class SaveBeachAction
{
    /**
     * The NWS link LinkBeachToNwsAction makes from the beach's center.
     */
    private const array NWS_LINK = ['nws_office', 'nws_grid_x', 'nws_grid_y', 'nws_zone', 'nws_station', 'nws_linked_at'];

    public function __construct(
        private BeachRepository $beaches,
        private LinkBeachStationsAction $linkStations,
        private AssignAccessPointsAction $assignPoints,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?Beach $beach, array $data): Beach
    {
        $required = $beach === null ? 'required' : 'sometimes';

        if (array_key_exists('assign_keywords', $data) && is_array($data['assign_keywords'])) {
            $data['assign_keywords'] = array_values(array_filter(
                array_map(fn (mixed $keyword): mixed => is_string($keyword) ? trim($keyword) : $keyword, $data['assign_keywords']),
                fn (mixed $keyword): bool => $keyword !== '',
            ));
        }

        foreach (['tide_station', 'water_temp_station', 'uv_zip', 'water_quality_site_id'] as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }

        // Station ids and ZIPs are numeric: the dashboard's selects send them as integers.
        foreach (['tide_station', 'water_temp_station', 'uv_zip'] as $field) {
            if (is_int($data[$field] ?? null)) {
                $data[$field] = (string) $data[$field];
            }
        }

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($data, [
            'name' => [$required, 'string', 'max:120'],
            'slug' => [$required, 'string', 'max:140', 'regex:'.Slug::PATTERN, Rule::unique('beaches', 'slug')->ignore($beach?->id)],
            'town_id' => [$required, 'integer', Rule::exists('towns', 'id')],
            'county' => [$required, Rule::enum(County::class)],
            'latitude' => [$required, 'numeric', 'between:29,31.5'],
            'longitude' => [$required, 'numeric', 'between:-88,-84.5'],
            'is_visible' => ['sometimes', 'boolean'],
            'wikidata' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^Q[1-9]\d*$/'],
            'assign_radius_miles' => ['sometimes', 'numeric', 'between:0.1,10'],
            'assign_keywords' => ['sometimes', 'nullable', 'array'],
            'assign_keywords.*' => ['string', 'max:60'],
            'tide_station' => ['sometimes', 'nullable', 'string', Rule::in(LinkBeachStationsAction::keys('tide'))],
            'water_temp_station' => ['sometimes', 'nullable', 'string', Rule::in(LinkBeachStationsAction::keys('water_temp'))],
            'uv_zip' => ['sometimes', 'nullable', 'string', Rule::in(LinkBeachStationsAction::keys('uv_zips'))],
            'water_quality_site_id' => ['sometimes', 'nullable', 'integer', Rule::exists('water_quality_sites', 'id')],
        ], [
            'slug.regex' => Slug::MESSAGE,
            'wikidata.regex' => SaveTownAction::WIKIDATA_MESSAGE,
            'latitude.between' => 'Enter a latitude on the Emerald Coast (between 29 and 31.5).',
            'longitude.between' => 'Enter a longitude on the Emerald Coast (between -88 and -84.5).',
            'assign_radius_miles.between' => 'Enter a radius between 0.1 and 10 miles.',
        ])->validate();

        if (($validated['assign_keywords'] ?? null) === []) {
            $validated['assign_keywords'] = null;
        }

        if ($beach !== null && self::moves($beach, $validated)) {
            $validated += array_fill_keys(self::NWS_LINK, null);
        }

        $saved = DB::transaction(function () use ($beach, $validated): Beach {
            $beach = $beach === null ? $this->beaches->create($validated) : $this->beaches->update($beach, $validated);
            $beach = $this->linkStations->execute($beach);
            $this->assignPoints->execute();

            return $beach;
        });

        SiteContentChanged::dispatch();

        return $saved;
    }

    /**
     * Whether the save moves the beach's center: NWS links the old center,
     * so the link is cleared and the next weather run makes it again.
     *
     * @param  array<string, mixed>  $validated
     */
    private static function moves(Beach $beach, array $validated): bool
    {
        foreach (['latitude', 'longitude'] as $field) {
            if (array_key_exists($field, $validated) && abs((float) $validated[$field] - (float) $beach->{$field}) > 0.0000001) {
                return true;
            }
        }

        return false;
    }
}
