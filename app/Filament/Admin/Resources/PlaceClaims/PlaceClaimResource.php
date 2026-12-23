<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PlaceClaims;

use App\Actions\PlaceClaim\ApprovePlaceClaimAction;
use App\Actions\PlaceClaim\RejectPlaceClaimAction;
use App\Enums\ReviewStatus;
use App\Filament\Admin\Resources\PlaceClaims\Pages\ListPlaceClaims;
use App\Models\PlaceClaim;
use App\Repositories\PlaceClaimRepository;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Members asking to manage a place's page: check the role and contact,
 * then approve (the member manages the page) or decline with a note.
 */
final class PlaceClaimResource extends Resource
{
    protected static ?string $model = PlaceClaim::class;

    protected static ?string $slug = 'place-claims';

    protected static ?string $navigationLabel = 'Claims';

    protected static ?string $modelLabel = 'claim';

    protected static bool $isGloballySearchable = false;

    protected static string|\UnitEnum|null $navigationGroup = 'Members';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?int $navigationSort = 30;

    public static function getNavigationBadge(): ?string
    {
        $pending = app(PlaceClaimRepository::class)->pendingCount();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /**
     * @return Builder<PlaceClaim>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(PlaceClaimRepository::class)->query()->with(['place', 'user']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('place.name')->label('Place')
                    ->url(fn (PlaceClaim $record): string => route('places.show', $record->place->slug), shouldOpenInNewTab: true),
                TextColumn::make('user.name')->label('Member')->description(fn (PlaceClaim $record): string => $record->user->email),
                TextColumn::make('role')->label('Role'),
                TextColumn::make('contact')->label('Contact'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state->label())
                    ->color(fn (ReviewStatus $state): string => match ($state) {
                        ReviewStatus::Approved => 'success',
                        ReviewStatus::Pending => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label('Asked')->since()->sortable(),
            ])
            ->recordActions([
                Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (PlaceClaim $record): bool => $record->status === ReviewStatus::Pending)
                    ->requiresConfirmation()->modalDescription('The member manages this page from now on; other waiting claims on it are declined.')
                    ->action(function (PlaceClaim $record): void {
                        app(ApprovePlaceClaimAction::class)->execute($record);
                        Notification::make()->title('Approved. The member has been told.')->success()->send();
                    }),
                Action::make('reject')->label('Don\'t approve')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (PlaceClaim $record): bool => $record->status === ReviewStatus::Pending)
                    ->schema([Textarea::make('note')->label('Note to the member (optional)')->rows(3)->maxLength(RejectPlaceClaimAction::NOTE_MAX)])
                    ->action(function (PlaceClaim $record, array $data): void {
                        app(RejectPlaceClaimAction::class)->execute($record, is_string($data['note'] ?? null) ? $data['note'] : null);
                        Notification::make()->title('Not approved. The member has been told.')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPlaceClaims::route('/')];
    }
}
