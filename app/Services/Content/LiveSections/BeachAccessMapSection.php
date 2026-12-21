<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Enums\AccessPointSource;
use App\Enums\ImportSource;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Repositories\BeachRepository;
use Filament\Forms\Components\Select;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

/**
 * A map of a beach's public access points, with the same points listed
 * under it: the chosen beach, else the page's beach, else the beach
 * nearest the page's town.
 */
final readonly class BeachAccessMapSection implements LiveSection
{
    public function __construct(private BeachRepository $beaches) {}

    public function type(): string
    {
        return 'beach_access_map';
    }

    public function label(): string
    {
        return 'Beach access map';
    }

    public function variants(): array
    {
        return ['map'];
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
        /** @var Collection<int, BeachAccessPoint> $points */
        $points = $beach === null ? collect() : $beach->accessPoints()->get();

        return view("site.sections.beach_access_map.{$variant}", [
            'beach' => $beach,
            'points' => $points,
            'listId' => $beach === null ? '' : "beach-access-{$beach->id}",
            'credits' => self::credits($points),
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
     * Who to credit: the imported sources of the points shown.
     *
     * @param  Collection<int, BeachAccessPoint>  $points
     * @return list<string>
     */
    private static function credits(Collection $points): array
    {
        $imports = [AccessPointSource::Fdep->value => ImportSource::FdepAccess, AccessPointSource::Walton->value => ImportSource::WaltonAccess];

        return $points->map(fn (BeachAccessPoint $point): ?ImportSource => $imports[$point->source->value] ?? null)
            ->filter()
            ->unique()
            ->map(fn (ImportSource $source): string => $source->credit())
            ->values()
            ->all();
    }
}
