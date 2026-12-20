<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Media;

use App\Enums\MediaSource;
use App\Filament\Admin\Resources\Media\Pages\CreateMedia;
use App\Filament\Admin\Resources\Media\Pages\EditMedia;
use App\Filament\Admin\Resources\Media\Pages\ListMedia;
use App\Models\Media;
use App\Services\Media\MediaUploader;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * The picture library: upload, alt text and credits. Pictures are never
 * deleted here (pages may use them).
 */
final class MediaResource extends Resource
{
    protected static ?string $model = Media::class;

    protected static ?string $slug = 'media';

    protected static ?string $modelLabel = 'picture';

    protected static ?string $pluralModelLabel = 'pictures';

    protected static ?string $navigationLabel = 'Pictures';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?int $navigationSort = 50;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FileUpload::make('upload')
                ->label('Picture')
                ->helperText('JPG, PNG or WebP, up to 12 MB. Phone photos are turned upright and their location data removed.')
                ->required()
                ->storeFiles(false)
                ->maxSize(MediaUploader::MAX_MEGABYTES * 1024)
                ->columnSpanFull()
                ->visibleOn('create'),
            TextInput::make('alt')->label('Alt text')->maxLength(200)
                ->helperText('What the picture shows, for people who cannot see it.')
                ->columnSpanFull(),
            Select::make('source')->options(MediaSource::options())->default(MediaSource::OwnerUpload->value)->required()->visibleOn('edit'),
            TextInput::make('credit')->label('Credit (photographer)')->maxLength(200),
            TextInput::make('license')->maxLength(100)->placeholder('CC BY-SA 4.0'),
            TextInput::make('credit_url')->label('Credit link')->url()->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('thumbnail')->label('')->state(fn (Media $record): string => $record->url(480))->imageHeight(56),
                TextColumn::make('alt')->label('Alt text')->searchable()->limit(60)->placeholder('—'),
                TextColumn::make('source')->badge()->formatStateUsing(fn (MediaSource $state): string => $state->label()),
                TextColumn::make('credit')->placeholder('—')->searchable(),
                TextColumn::make('size')->state(fn (Media $record): string => "{$record->width} × {$record->height}"),
                TextColumn::make('created_at')->label('Added')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('source')->options(MediaSource::options()),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMedia::route('/'),
            'create' => CreateMedia::route('/create'),
            'edit' => EditMedia::route('/{record}/edit'),
        ];
    }
}
