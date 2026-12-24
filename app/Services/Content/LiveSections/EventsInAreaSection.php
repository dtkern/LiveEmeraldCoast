<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Models\Area;
use App\Models\Town;
use App\Repositories\EventRepository;
use App\Repositories\TownRepository;
use App\Services\Location\CurrentTown;
use App\Support\Weekend;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\View\View;

/**
 * The listed events near the page, upcoming or this weekend: on a beach or
 * town page the towns of the town's areas, on an area page the area's
 * towns, elsewhere the visitor's town's (CurrentTown, read per request). It
 * links the town's
 * weekend page, else the area's events list.
 */
final readonly class EventsInAreaSection implements LiveSection
{
    public const int MIN_LIMIT = 3;

    public const int MAX_LIMIT = 12;

    public const int DEFAULT_LIMIT = 6;

    public const string UPCOMING = 'upcoming';

    public const string WEEKEND = 'weekend';

    public function __construct(
        private EventRepository $events,
        private TownRepository $towns,
    ) {}

    public function type(): string
    {
        return 'events_in_area';
    }

    public function label(): string
    {
        return 'Events in this area';
    }

    public function variants(): array
    {
        return ['cards', 'list'];
    }

    public function fields(): array
    {
        return ['heading', 'window', 'limit'];
    }

    public function formSchema(): array
    {
        return [
            TextInput::make('heading')
                ->label('Heading')
                ->maxLength(120)
                ->placeholder('Events in this area, or This weekend'),
            Select::make('window')
                ->label('Which events')
                ->options([self::UPCOMING => 'Upcoming', self::WEEKEND => 'This weekend'])
                ->placeholder('Upcoming'),
            TextInput::make('limit')
                ->label('How many events')
                ->numeric()
                ->integer()
                ->minValue(self::MIN_LIMIT)
                ->maxValue(self::MAX_LIMIT)
                ->placeholder((string) self::DEFAULT_LIMIT),
        ];
    }

    public function render(array $data, string $variant, PageContext $context): View
    {
        $weekend = ($data['window'] ?? null) === self::WEEKEND;
        $heading = is_string($data['heading'] ?? null) && trim($data['heading']) !== ''
            ? trim($data['heading'])
            : ($weekend ? 'This weekend' : 'Events in this area');
        [$town, $area, $townIds] = $this->place($context);
        $window = $weekend ? Weekend::around(now()->toImmutable()) : [null, null];
        $events = $townIds === [] ? collect() : $this->events->listedInTowns($townIds, $window[0], $window[1], self::limit($data['limit'] ?? null));

        return view("site.sections.events_in_area.{$variant}", [
            'heading' => $heading,
            'empty' => $weekend ? 'Nothing is listed for this weekend yet.' : 'No upcoming events are listed for this area yet.',
            'events' => $events,
            'footer' => match (true) {
                $weekend && $town !== null => ['label' => "See this weekend in {$town->name}", 'url' => route('towns.weekend', $town->slug)],
                $area !== null => ['label' => "All events in {$area->name}", 'url' => route('events.index', ['area' => $area->slug])],
                default => ['label' => 'All upcoming events', 'url' => route('events.index', ['area' => 'all'])],
            },
        ]);
    }

    public static function limit(mixed $value): int
    {
        return is_numeric($value) ? max(self::MIN_LIMIT, min(self::MAX_LIMIT, (int) $value)) : self::DEFAULT_LIMIT;
    }

    /**
     * The page's town (the visitor's when the page has no place), its first
     * area, and the visible towns the events come from.
     *
     * @return array{0: Town|null, 1: Area|null, 2: list<int>}
     */
    private function place(PageContext $context): array
    {
        if ($context->town === null && $context->area !== null) {
            return [null, $context->area, $this->towns->visibleIdsInArea($context->area)];
        }

        $town = $context->town ?? app(CurrentTown::class)->town();   // scoped per request, so not injected at boot

        if ($town === null) {
            return [null, null, []];
        }

        return [$town, $context->area ?? $town->areas->first(), $this->towns->visibleIdsNear($town)];
    }
}
