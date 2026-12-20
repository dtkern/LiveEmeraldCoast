<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Models\Area;
use App\Models\Town;
use App\Repositories\AreaRepository;
use App\Support\Distance;
use Filament\Forms\Components\Select;
use Illuminate\Contracts\View\View;

/**
 * The visible towns of an area (the chosen one, else the page's area, else
 * the first area), each with its distance from the page's town.
 */
final readonly class TownsInAreaSection implements LiveSection
{
    public function __construct(private AreaRepository $areas) {}

    public function type(): string
    {
        return 'towns_in_area';
    }

    public function label(): string
    {
        return 'Towns in the area';
    }

    public function variants(): array
    {
        return ['list', 'chips'];
    }

    public function fields(): array
    {
        return ['area_id'];
    }

    public function formSchema(): array
    {
        return [
            Select::make('area_id')
                ->label('Area')
                ->placeholder('The area of the page')
                ->options(fn (): array => $this->areas->ordered()->pluck('name', 'id')->all()),
        ];
    }

    public function render(array $data, string $variant, PageContext $context): View
    {
        $areas = $this->areas->ordered();
        $areaId = is_numeric($data['area_id'] ?? null) ? (int) $data['area_id'] : null;

        /** @var Area|null $area */
        $area = ($areaId !== null ? $areas->firstWhere('id', $areaId) : null)
            ?? ($context->area !== null ? $areas->firstWhere('id', $context->area->id) : null)
            ?? $areas->first();

        $towns = [];

        foreach ($area === null ? [] : $area->towns as $town) {
            /** @var Town $town */
            $towns[] = [
                'town' => $town,
                'miles' => $context->town === null || $context->town->is($town) ? null : (int) round(Distance::miles(
                    (float) $context->town->latitude,
                    (float) $context->town->longitude,
                    (float) $town->latitude,
                    (float) $town->longitude,
                )),
            ];
        }

        return view("site.sections.towns_in_area.{$variant}", [
            'area' => $area,
            'towns' => $towns,
            'context' => $context,
        ]);
    }
}
