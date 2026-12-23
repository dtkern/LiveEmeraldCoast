<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\MyPlaces;

use App\Actions\PlaceClaim\ClaimPlaceAction;
use App\Filament\Account\Resources\Events\EventResource;
use App\Filament\Account\Resources\MyPlaces\Pages\ClaimPlace;
use App\Filament\Account\Resources\MyPlaces\Pages\EditMyPlace;
use App\Filament\Account\Resources\MyPlaces\Pages\ListMyPlaces;
use App\Models\Place;
use App\Repositories\PlaceRepository;
use App\Services\Media\MediaUploader;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "My places": the places a member manages for their business, the
 * form to keep one up to date, and the page to claim one. Every query is
 * the member's own (PlaceRepository::claimedByQuery), so another place's
 * edit page is a 404.
 */
final class MyPlaceResource extends Resource
{
    protected static ?string $model = Place::class;

    protected static ?string $slug = 'places';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    protected static ?string $navigationLabel = 'My places';

    protected static ?string $modelLabel = 'place';

    protected static ?string $pluralModelLabel = 'My places';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 30;

    /**
     * @return Builder<Place>
     */
    public static function getEloquentQuery(): Builder
    {
        $id = auth()->id();

        return app(PlaceRepository::class)->claimedByQuery(is_numeric($id) ? (int) $id : null);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('What visitors see')->columns(2)->schema([
                TextInput::make('opening_hours')->label('Hours')->maxLength(255)->columnSpanFull()
                    ->helperText('As you would write them on the door, e.g. "Mo-Sa 11:00-21:00; Su 12:00-20:00".'),
                TextInput::make('phone')->label('Phone')->tel()->maxLength(40),
                TextInput::make('website')->label('Website')->url()->maxLength(500)->placeholder('https://…'),
                Textarea::make('description')->label('About the place')->rows(6)->maxLength(2000)->columnSpanFull(),
                FileUpload::make('photo')->label('Main photo')->image()->disk('local')->directory(EventResource::UPLOAD_DIRECTORY)->visibility('private')->preventFilePathTampering()
                    ->maxSize(MediaUploader::MAX_MEGABYTES * 1024)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->columnSpanFull()
                    ->helperText('JPG, PNG or WebP, up to 12 MB. It replaces the page\'s photo and is credited to your display name.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->emptyStateHeading('You don\'t manage a place yet')
            ->emptyStateDescription('Find your business on the site and choose "Claim this page".')
            ->columns([
                TextColumn::make('name')->label('Place')
                    ->url(fn (Place $record): string => route('places.show', $record->slug), shouldOpenInNewTab: true),
                TextColumn::make('town.name')->label('Town'),
                TextColumn::make('updated_at')->label('Last change')->since(),
            ])
            ->recordActions([EditAction::make()->label('Update')]);
    }

    /**
     * The role and contact fields of a claim.
     *
     * @return list<TextInput>
     */
    public static function claimFields(): array
    {
        return [
            TextInput::make('role')->label('Your role at the business')->required()->maxLength(ClaimPlaceAction::ROLE_MAX)->placeholder('Owner, manager…'),
            TextInput::make('contact')->label('A business phone or email we can check')->required()->maxLength(ClaimPlaceAction::CONTACT_MAX),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyPlaces::route('/'),
            'claim' => ClaimPlace::route('/claim/{place}'),
            'edit' => EditMyPlace::route('/{record}/edit'),
        ];
    }
}
