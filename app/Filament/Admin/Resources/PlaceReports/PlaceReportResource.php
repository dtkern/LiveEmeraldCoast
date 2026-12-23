<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PlaceReports;

use App\Actions\PlaceReport\ConfirmPlaceClosedAction;
use App\Actions\PlaceReport\DismissPlaceReportsAction;
use App\Enums\PlaceReportReason;
use App\Filament\Admin\Resources\PlaceReports\Pages\ListPlaceReports;
use App\Filament\Admin\Resources\Places\PlaceResource;
use App\Models\Place;
use App\Repositories\PlaceReportRepository;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Visitors' reports, one row per place with open reports: how many of
 * each reason, whether the reports hid it, and the owner's two answers
 * (keep it showing, or mark it closed for good).
 */
final class PlaceReportResource extends Resource
{
    protected static ?string $model = Place::class;

    protected static ?string $slug = 'place-reports';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $modelLabel = 'reported place';

    protected static ?string $pluralModelLabel = 'Reports';

    protected static bool $isGloballySearchable = false;

    protected static string|\UnitEnum|null $navigationGroup = 'Guide';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?int $navigationSort = 34;

    public static function getNavigationBadge(): ?string
    {
        $count = app(PlaceReportRepository::class)->reportedPlaceCount();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /**
     * @return Builder<Place>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(PlaceReportRepository::class)->reportedPlacesQuery()->with('town');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_reported_at', 'desc')
            ->emptyStateHeading('No open reports')
            ->columns([
                TextColumn::make('name')->label('Place')
                    ->description(fn (Place $record): string => "{$record->kind->label()} in {$record->town->name}"),
                TextColumn::make('reasons')->label('Reasons')->wrap()
                    ->getStateUsing(fn (Place $record): string => self::reasons($record)),
                TextColumn::make('hidden')->label('Hidden')
                    ->getStateUsing(fn (Place $record): string => $record->hidden_by_reports_at === null ? '—' : 'Hidden by reports')
                    ->badge()->color(fn (string $state): string => $state === '—' ? 'gray' : 'danger'),
                TextColumn::make('last_reported_at')->label('Last report')->since()->sortable(),
            ])
            ->recordActions([
                Action::make('reports')->label('Read reports')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->color('gray')
                    ->modalHeading(fn (Place $record): string => "Reports on {$record->name}")
                    ->modalContent(fn (Place $record): View => view('filament.admin.place-reports', ['reports' => app(PlaceReportRepository::class)->openFor($record)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                Action::make('keep')->label('Keep showing')->icon(Heroicon::OutlinedEye)->color('success')
                    ->action(function (Place $record): void {
                        app(DismissPlaceReportsAction::class)->execute($record);
                        Notification::make()->title("{$record->name} shows on the site.")->success()->send();
                    }),
                Action::make('close')->label('Mark closed')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->requiresConfirmation()->modalDescription('The place is hidden for good; the import will not show it again.')
                    ->action(function (Place $record): void {
                        app(ConfirmPlaceClosedAction::class)->execute($record);
                        Notification::make()->title("{$record->name} is hidden for good.")->success()->send();
                    }),
                Action::make('edit')->label('Edit place')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->url(fn (Place $record): string => PlaceResource::getUrl('edit', ['record' => $record])),
            ]);
    }

    /** "It's closed for good: 3, The hours are wrong: 1". */
    public static function reasons(Place $place): string
    {
        $parts = [];

        foreach (app(PlaceReportRepository::class)->openReasonCounts($place) as $reason => $count) {
            $parts[] = PlaceReportReason::from($reason)->label().": {$count}";
        }

        return implode(', ', $parts);
    }

    public static function getPages(): array
    {
        return ['index' => ListPlaceReports::route('/')];
    }
}
