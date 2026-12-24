<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Models\Beach;
use App\Repositories\BeachRepository;
use App\Services\Conditions\BeachConditionsService;
use App\Support\Distance;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

/**
 * The beaches nearest the page: measured from the page's beach (left out
 * of the list), else from its town; with only an area known, that area's
 * beaches by name. Each with its town, distance and today's rip current risk.
 */
final readonly class BeachesNearbySection implements LiveSection
{
    public const int MIN_LIMIT = 3;

    public const int MAX_LIMIT = 12;

    public const int DEFAULT_LIMIT = 6;

    public function __construct(
        private BeachRepository $beaches,
        private BeachConditionsService $conditions,
    ) {}

    public function type(): string
    {
        return 'beaches_nearby';
    }

    public function label(): string
    {
        return 'Beaches nearby';
    }

    public function variants(): array
    {
        return ['cards', 'list'];
    }

    public function fields(): array
    {
        return ['limit'];
    }

    public function formSchema(): array
    {
        return [
            TextInput::make('limit')
                ->label('How many beaches')
                ->numeric()
                ->integer()
                ->minValue(self::MIN_LIMIT)
                ->maxValue(self::MAX_LIMIT)
                ->placeholder((string) self::DEFAULT_LIMIT),
        ];
    }

    public function render(array $data, string $variant, PageContext $context): View
    {
        $limit = self::limit($data['limit'] ?? null);
        [$beaches, $origin] = $this->nearby($context, $limit);

        $rips = $this->conditions->ripTodayFor($beaches);
        $rows = $beaches->map(fn (Beach $beach): array => [
            'beach' => $beach,
            'miles' => $origin === null ? null : Distance::label(Distance::miles($origin[0], $origin[1], (float) $beach->latitude, (float) $beach->longitude)),
            'rip' => $rips[$beach->id] ?? null,
        ])->all();

        return view("site.sections.beaches_nearby.{$variant}", ['rows' => $rows]);
    }

    public static function limit(mixed $value): int
    {
        return is_numeric($value) ? max(self::MIN_LIMIT, min(self::MAX_LIMIT, (int) $value)) : self::DEFAULT_LIMIT;
    }

    /**
     * @return array{0: Collection<int, Beach>, 1: array{0: float, 1: float}|null}
     */
    private function nearby(PageContext $context, int $limit): array
    {
        if ($context->beach !== null) {
            $origin = [(float) $context->beach->latitude, (float) $context->beach->longitude];

            return [$this->beaches->nearestVisible($origin[0], $origin[1], $limit, $context->beach)->load('town'), $origin];
        }

        if ($context->town !== null) {
            $origin = [(float) $context->town->latitude, (float) $context->town->longitude];

            return [$this->beaches->nearestVisible($origin[0], $origin[1], $limit)->load('town'), $origin];
        }

        if ($context->area !== null) {
            /** @var list<int> $townIds */
            $townIds = $context->area->towns()->pluck('towns.id')->map(fn (mixed $id): int => (int) $id)->all();

            return [$this->beaches->visibleInTowns($townIds, $limit), null];
        }

        return [new Collection, null];
    }
}
