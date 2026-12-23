<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\Conditions\BeachConditions;
use App\Data\PageContext;
use App\Enums\AdSlot;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Services\Ads\SponsoredCards;
use App\Services\Conditions\BeachConditionsProvider;
use App\Services\Conditions\BeachConditionsService;
use Filament\Forms\Components\Select;
use Illuminate\Contracts\View\View;

/**
 * A beach's conditions on a page: the chosen beach, else the page's beach,
 * else the beach nearest the page's town. Always tells visitors to check
 * the posted flag: the site never says what it is. Under its heading, the
 * conditions sponsor (an own ad for the beach's town's areas) when one runs.
 */
final readonly class BeachConditionsSection implements LiveSection
{
    public function __construct(
        private BeachRepository $beaches,
        private BeachConditionsService $service,
        private SponsoredCards $cards,
    ) {}

    public function type(): string
    {
        return 'beach_conditions';
    }

    public function label(): string
    {
        return 'Beach conditions';
    }

    public function variants(): array
    {
        return ['panel', 'compact'];
    }

    public function fields(): array
    {
        return ['beach_id'];
    }

    public function formSchema(): array
    {
        return [
            Select::make('beach_id')
                ->label('Beach')
                ->placeholder("The page's beach, else the nearest beach")
                ->searchable()
                ->options(fn (): array => $this->beaches->visible()->pluck('name', 'id')->all()),
        ];
    }

    public function render(array $data, string $variant, PageContext $context): View
    {
        $beach = $this->beach($data, $context);
        $conditions = $beach === null ? null : $this->service->forBeach($beach);

        return view("site.sections.beach_conditions.{$variant}", [
            'beach' => $beach,
            'conditions' => $conditions,
            'items' => $conditions === null ? [] : BeachConditionsProvider::items($conditions),
            'credits' => $conditions === null ? [] : self::credits($conditions),
            'timezone' => (string) config('lec.display_timezone'),
            'context' => $context,
            'sponsor' => $this->cards->forTown(AdSlot::ConditionsSponsor, $beach?->town),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function beach(array $data, PageContext $context): ?Beach
    {
        $chosen = is_numeric($data['beach_id'] ?? null) ? $this->beaches->visible()->firstWhere('id', (int) $data['beach_id']) : null;

        if ($chosen instanceof Beach) {
            return $chosen;
        }

        if ($context->beach !== null) {
            return $context->beach;
        }

        return $context->town === null ? null : $this->beaches->nearestVisible((float) $context->town->latitude, (float) $context->town->longitude)->first();
    }

    /**
     * Who to credit: only the sources whose data is shown.
     *
     * @return list<string>
     */
    private static function credits(BeachConditions $conditions): array
    {
        $sources = array_keys(array_filter([
            ImportSource::NwsWeather->value => $conditions->weather !== null || $conditions->alerts !== [] || $conditions->today !== null || $conditions->tomorrow !== null,
            ImportSource::NoaaTides->value => $conditions->nextTides !== [] || $conditions->water !== null,
            ImportSource::EpaUv->value => $conditions->uv !== null,
            ImportSource::FwcRedTide->value => $conditions->redTide !== null,
            ImportSource::FdohSites->value => $conditions->waterQualitySite !== null,
        ]));

        return array_values(array_unique(array_map(fn (string $source): string => ImportSource::from($source)->credit(), $sources)));
    }
}
