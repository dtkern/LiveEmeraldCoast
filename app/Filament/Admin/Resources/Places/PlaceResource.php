<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Places;

use App\Actions\Event\SaveEventAction;
use App\Actions\Place\SavePlaceAction;
use App\Enums\PlaceCategory;
use App\Enums\PlaceKind;
use App\Filament\Admin\Resources\Places\Pages\CreatePlace;
use App\Filament\Admin\Resources\Places\Pages\EditPlace;
use App\Filament\Admin\Resources\Places\Pages\ListPlaces;
use App\Filament\Forms\MediaPicker;
use App\Filament\Forms\SeoFieldset;
use App\Models\Place;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Every place on the site: from OpenStreetMap, or the owner's own. The
 * owner adds places, corrects imported ones (what they change is locked
 * against the next import) and hides them. Saves through SavePlaceAction.
 */
final class PlaceResource extends Resource
{
    protected static ?string $model = Place::class;

    protected static ?string $recordTitleAttribute = 'name';

    /** The name labels records in messages; the dashboard has no global search. */
    protected static bool $isGloballySearchable = false;

    protected static ?string $navigationLabel = 'Places';

    protected static string|UnitEnum|null $navigationGroup = 'Guide';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 32;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Place')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(160)->columnSpanFull(),
                Select::make('kind')->required()->searchable()->selectablePlaceholder(false)
                    ->options(self::kindOptions()),
                TagsInput::make('cuisine')->helperText('For places to eat: Seafood, Pizza, …'),
                TextInput::make('brand')->maxLength(120),
                Toggle::make('is_visible')->label('Shown on the site')->default(true),
            ]),
            Section::make('Where')->columns(2)->schema([
                TextInput::make('address')->maxLength(255),
                Select::make('town_id')->label('Town')->required()->searchable()
                    ->relationship('town', 'name', fn (Builder $query) => $query->where('is_visible', true)->orderBy('name')),
                TextInput::make('latitude')->numeric()->helperText('Empty: the town\'s center'),
                TextInput::make('longitude')->numeric()->helperText('Empty: the town\'s center'),
            ]),
            Section::make('Details')->columns(2)->schema([
                TextInput::make('phone')->tel()->maxLength(40),
                TextInput::make('website')->maxLength(500)->placeholder('https://…')->rule(fn (): \Closure => SaveEventAction::webLinkRule()),
                TextInput::make('opening_hours')->label('Hours')->maxLength(255)->placeholder('Mo-Su 11:00-21:00')->columnSpanFull(),
                MediaPicker::make('main_media_id')->label('Picture'),
                TextInput::make('google_place_id')->label('Google place ID')->maxLength(255)->placeholder('ChIJ…')
                    ->helperText('Only the place ID is stored, as Google\'s terms require.'),
                Textarea::make('description')->rows(6)->maxLength(SavePlaceAction::DESCRIPTION_MAX)->columnSpanFull(),
            ]),
            SeoFieldset::make()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('town'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->limit(60),
                TextColumn::make('kind')->formatStateUsing(fn (PlaceKind $state): string => $state->label()),
                TextColumn::make('town.name')->label('Town'),
                TextColumn::make('source')->label('Source')->badge()->color('gray')
                    ->getStateUsing(fn (Place $record): string => $record->osm_id === null ? 'Owner' : 'OpenStreetMap'),
                IconColumn::make('claimed')->label('Claimed')->boolean()
                    ->getStateUsing(fn (Place $record): bool => $record->claimed_by_id !== null),
                TextColumn::make('attention')->label('Attention')->badge()
                    ->getStateUsing(fn (Place $record): string => self::attentionOf($record))
                    ->color(fn (string $state): string => $state === 'OK' ? 'gray' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->options(collect(PlaceCategory::cases())->mapWithKeys(fn (PlaceCategory $c): array => [$c->value => $c->label()])->all()),
                SelectFilter::make('kind')->options(self::kindOptions())->searchable(),
                SelectFilter::make('town_id')->label('Town')->relationship('town', 'name')->searchable(),
                SelectFilter::make('attention')
                    ->options(['missing' => 'Missing from OpenStreetMap', 'reported' => 'Hidden by reports', 'hidden' => 'Hidden', 'ok' => 'OK'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'missing' => $query->whereNotNull('missing_since'),
                        'reported' => $query->whereNotNull('hidden_by_reports_at'),
                        'hidden' => $query->where('is_visible', false),
                        'ok' => $query->where('is_visible', true)->whereNull('missing_since')->whereNull('hidden_by_reports_at'),
                        default => $query,
                    }),
            ])
            ->recordActions([EditAction::make()]);
    }

    /**
     * The first thing about the place the owner should know, else "OK".
     */
    public static function attentionOf(Place $place): string
    {
        return match (true) {
            $place->hidden_by_reports_at !== null => 'Hidden by reports',
            $place->missing_since !== null => 'Missing from OpenStreetMap',
            ! $place->is_visible => 'Hidden',
            default => 'OK',
        };
    }

    /**
     * @return array<string, array<string, string>> grouped by category
     */
    private static function kindOptions(): array
    {
        $options = [];

        foreach (PlaceCategory::cases() as $category) {
            foreach (PlaceKind::of($category) as $kind) {
                $options[$category->label()][$kind->value] = $kind->label();
            }
        }

        return $options;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlaces::route('/'),
            'create' => CreatePlace::route('/create'),
            'edit' => EditPlace::route('/{record}/edit'),
        ];
    }
}
