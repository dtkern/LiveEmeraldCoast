<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\Photos;

use App\Actions\GalleryPhoto\RemovePhotoAction;
use App\Enums\ReviewStatus;
use App\Filament\Account\Resources\Photos\Pages\ListPhotos;
use App\Filament\Account\Resources\Photos\Pages\UploadPhotos;
use App\Models\GalleryPhoto;
use App\Models\User;
use App\Repositories\GalleryPhotoRepository;
use App\Support\PhotoPlace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "My photos": the photos a member shared, where they stand in review, and
 * the upload page. Every query is the signed-in member's own.
 */
final class PhotoResource extends Resource
{
    /** Where uploads wait on the local disk until the Action has their bytes. */
    public const string UPLOAD_DIRECTORY = 'member-uploads';

    protected static ?string $model = GalleryPhoto::class;

    protected static ?string $slug = 'photos';

    protected static ?string $navigationLabel = 'My photos';

    protected static ?string $modelLabel = 'photo';

    protected static ?string $pluralModelLabel = 'My photos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?int $navigationSort = 20;

    /**
     * @return Builder<GalleryPhoto>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $member */
        $member = auth()->user();

        return $member === null
            ? app(GalleryPhotoRepository::class)->query()->whereRaw('1 = 0')
            : app(GalleryPhotoRepository::class)->ofMember($member)->with(['media', 'subject']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('You have not shared a photo yet')
            ->columns([
                ImageColumn::make('thumbnail')->label('Photo')
                    ->getStateUsing(fn (GalleryPhoto $record): string => $record->media->url(480)),
                TextColumn::make('place')->label('Place')
                    ->getStateUsing(fn (GalleryPhoto $record): string => PhotoPlace::name($record))
                    ->url(fn (GalleryPhoto $record): ?string => PhotoPlace::url($record), shouldOpenInNewTab: true),
                TextColumn::make('caption')->label('Caption')->limit(60)->placeholder('—'),
                TextColumn::make('review_status')->label('Status')->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state === ReviewStatus::Approved ? 'Live' : $state->label())
                    ->color(fn (ReviewStatus $state): string => match ($state) {
                        ReviewStatus::Approved => 'success',
                        ReviewStatus::Pending => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('review_note')->label('Note from the editor')->wrap()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label('Remove')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (GalleryPhoto $record): bool => $record->review_status !== ReviewStatus::Removed)
                    ->requiresConfirmation()
                    ->modalDescription('The photo is taken off the site.')
                    ->action(function (GalleryPhoto $record): void {
                        /** @var User $member */
                        $member = auth()->user();
                        app(RemovePhotoAction::class)->execute($record, $member);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPhotos::route('/'),
            'upload' => UploadPhotos::route('/upload'),
        ];
    }
}
