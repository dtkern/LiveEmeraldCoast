<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Beaches;

use App\Actions\Beach\LinkBeachStationsAction;
use App\Actions\Beach\MergeBeachesAction;
use App\Enums\County;
use App\Filament\Admin\Resources\Beaches\Pages\CreateBeach;
use App\Filament\Admin\Resources\Beaches\Pages\EditBeach;
use App\Filament\Admin\Resources\Beaches\Pages\ListBeaches;
use App\Filament\Admin\Resources\Beaches\RelationManagers\AccessPointsRelationManager;
use App\Models\Beach;
use App\Models\Town;
use App\Models\WaterQualitySite;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Beaches: the named beaches with a page each, the radius and keywords
 * that gather their access points, and the stations their conditions come
 * from. Saves through SaveBeachAction; merges through MergeBeachesAction.
 */
final class BeachResource extends Resource
{
    protected static ?string $model = Beach::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static string|UnitEnum|null $navigationGroup = 'Beaches';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Beach')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('slug')->label('Address')->prefix('/beaches/')->required()->maxLength(140),
                Select::make('town_id')->label('Town')->required()->searchable()
                    ->options(fn (): array => Town::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('county')->options(County::options())->required(),
                TextInput::make('latitude')->numeric()->required()->helperText('Beach center, e.g. 30.3825'),
                TextInput::make('longitude')->numeric()->required()->helperText('Beach center, e.g. -86.4234'),
                Toggle::make('is_visible')->label('Shown on the site')->default(true),
                TextInput::make('wikidata')->label('Wikidata id')->maxLength(20)->placeholder('Q1018553')
                    ->helperText('Its picture on Wikidata becomes the page picture while there is no photo of its own.'),
            ]),
            Section::make('Access points')->columns(2)->schema([
                TextInput::make('assign_radius_miles')->label('Radius (miles)')->numeric()->required()->default(1)
                    ->minValue(0.1)->maxValue(10)->step(0.1)
                    ->helperText('Access points within this distance of the center join this beach (the nearest beach wins).'),
                TagsInput::make('assign_keywords')->label('Keywords')
                    ->helperText('Only access points whose name contains one of these words join this beach. Leave empty to take every access point in range.'),
            ]),
            Section::make('Conditions sources')->columns(3)->schema([
                Select::make('tide_station')->label('Tide station')->options(LinkBeachStationsAction::options('tide'))->placeholder('The nearest one')
                    ->helperText('Empty: the nearest one'),
                Select::make('water_temp_station')->label('Water temperature station')->options(LinkBeachStationsAction::options('water_temp'))->placeholder('The nearest one')
                    ->helperText('Empty: the nearest one'),
                Select::make('uv_zip')->label('UV forecast ZIP')->options(LinkBeachStationsAction::options('uv_zips'))->placeholder('The nearest one')
                    ->helperText('Empty: the nearest one'),
                Select::make('water_quality_site_id')->label('Water quality sampling site')->searchable()->placeholder('The nearest one')
                    ->options(fn (): array => WaterQualitySite::query()->where('is_active', true)->whereNull('missing_since')->orderBy('name')
                        ->get()->mapWithKeys(fn (WaterQualitySite $site): array => [$site->id => "{$site->name} ({$site->station_id})"])->all())
                    ->helperText('Florida Health tests the water here. Empty: the nearest one within 2 miles.')
                    ->columnSpan(3),
                TextEntry::make('nws_zone')->label('NWS zone')->placeholder('Not linked yet')->helperText('Linked automatically'),
                TextEntry::make('nws_grid')->label('NWS forecast grid')->placeholder('Not linked yet')
                    ->state(fn (?Beach $record): ?string => $record?->nws_office === null ? null : "{$record->nws_office} {$record->nws_grid_x},{$record->nws_grid_y}")
                    ->helperText('Linked automatically'),
                TextEntry::make('nws_station')->label('NWS weather station')->placeholder('Not linked yet')->helperText('Linked automatically'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('town.name')->label('Town')->sortable(),
                TextColumn::make('county')->formatStateUsing(fn (County $state): string => $state->label())->sortable(),
                TextColumn::make('access_points_count')->label('Access points')->counts('accessPoints')->sortable(),
                IconColumn::make('is_visible')->label('Shown')->boolean(),
            ])
            ->filters([
                SelectFilter::make('county')->options(County::options()),
                TernaryFilter::make('is_visible')->label('Shown'),
            ])
            ->recordActions([
                EditAction::make(),
                self::mergeAction(),
            ]);
    }

    public static function getRelations(): array
    {
        return [AccessPointsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBeaches::route('/'),
            'create' => CreateBeach::route('/create'),
            'edit' => EditBeach::route('/{record}/edit'),
        ];
    }

    private static function mergeAction(): Action
    {
        return Action::make('merge')
            ->label('Merge into…')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('gray')
            ->visible(fn (Beach $record): bool => $record->is_visible)
            ->modalHeading(fn (Beach $record): string => "Merge {$record->name}")
            ->modalDescription('Its access points move to the beach you pick, it is hidden, and its address redirects there (301), so links and search results keep working.')
            ->schema([
                Select::make('into_id')->label('Into')->required()->searchable()
                    ->options(fn (Beach $record): array => Beach::query()->where('is_visible', true)->whereKeyNot($record->id)->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->action(function (Beach $record, array $data, Action $action): void {
                $into = Beach::query()->findOrFail($data['into_id']);

                try {
                    app(MergeBeachesAction::class)->execute($record, $into);
                } catch (ValidationException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title("{$record->name} now redirects to {$into->name}.")->success()->send();
            });
    }
}
