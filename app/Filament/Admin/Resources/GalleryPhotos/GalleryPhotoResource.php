<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GalleryPhotos;

use App\Actions\GalleryPhoto\ApprovePhotoAction;
use App\Actions\GalleryPhoto\RejectPhotoAction;
use App\Actions\GalleryPhoto\RemovePhotoAction;
use App\Actions\GalleryPhoto\SetMainPhotoAction;
use App\Enums\ReviewStatus;
use App\Filament\Admin\Resources\GalleryPhotos\Pages\ListGalleryPhotos;
use App\Models\GalleryPhoto;
use App\Repositories\GalleryPhotoRepository;
use App\Support\PhotoPlace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Members' photos of towns and beaches: approve them into the galleries,
 * decline them with a note, remove them, and make one a page's main photo.
 */
final class GalleryPhotoResource extends Resource
{
    protected static ?string $model = GalleryPhoto::class;

    protected static ?string $slug = 'gallery-photos';

    protected static ?string $navigationLabel = 'Member photos';

    protected static ?string $modelLabel = 'member photo';

    protected static string|\UnitEnum|null $navigationGroup = 'Members';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?int $navigationSort = 20;

    public static function getNavigationBadge(): ?string
    {
        $pending = app(GalleryPhotoRepository::class)->pendingCount();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /**
     * @return Builder<GalleryPhoto>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(GalleryPhotoRepository::class)->query()->with(['media', 'subject', 'user']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('thumbnail')->label('Photo')
                    ->getStateUsing(fn (GalleryPhoto $record): string => $record->media->url(480)),
                TextColumn::make('place')->label('Place')
                    ->getStateUsing(fn (GalleryPhoto $record): string => PhotoPlace::name($record))
                    ->url(fn (GalleryPhoto $record): ?string => PhotoPlace::url($record), shouldOpenInNewTab: true),
                TextColumn::make('user.name')->label('Member'),
                TextColumn::make('caption')->label('Caption')->limit(60)->placeholder('—'),
                TextColumn::make('created_at')->label('Submitted')->since()->sortable(),
            ])
            ->recordActions([
                Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (GalleryPhoto $record): bool => $record->review_status === ReviewStatus::Pending)
                    ->action(function (GalleryPhoto $record): void {
                        app(ApprovePhotoAction::class)->execute($record);
                        Notification::make()->title('Approved. The member hears that it is live.')->success()->send();
                    }),
                Action::make('reject')->label('Don\'t approve')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (GalleryPhoto $record): bool => $record->review_status === ReviewStatus::Pending)
                    ->schema([Textarea::make('note')->label('Note to the member (optional)')->rows(3)->maxLength(RejectPhotoAction::NOTE_MAX)])
                    ->action(function (GalleryPhoto $record, array $data): void {
                        app(RejectPhotoAction::class)->execute($record, is_string($data['note'] ?? null) ? $data['note'] : null);
                        Notification::make()->title('Not approved. The member has been told.')->success()->send();
                    }),
                Action::make('makeMain')->label('Make main photo')->icon(Heroicon::OutlinedStar)->color('gray')
                    ->visible(fn (GalleryPhoto $record): bool => $record->review_status === ReviewStatus::Approved)
                    ->action(function (GalleryPhoto $record): void {
                        app(SetMainPhotoAction::class)->execute($record);
                        Notification::make()->title('This is now the main photo of '.PhotoPlace::name($record).'.')->success()->send();
                    }),
                Action::make('remove')->label('Remove')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (GalleryPhoto $record): bool => $record->review_status !== ReviewStatus::Removed)
                    ->requiresConfirmation()->modalDescription('The photo is taken off the site.')
                    ->action(function (GalleryPhoto $record): void {
                        app(RemovePhotoAction::class)->execute($record);
                        Notification::make()->title('Removed.')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListGalleryPhotos::route('/')];
    }
}
