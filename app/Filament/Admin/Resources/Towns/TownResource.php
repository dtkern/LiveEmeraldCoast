<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Towns;

use App\Enums\County;
use App\Filament\Admin\Resources\Towns\Pages\CreateTown;
use App\Filament\Admin\Resources\Towns\Pages\EditTown;
use App\Filament\Admin\Resources\Towns\Pages\ListTowns;
use App\Models\Area;
use App\Models\Town;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Towns: name, address, county, center, visibility and areas.
 */
final class TownResource extends Resource
{
    protected static ?string $model = Town::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('slug')->label('Address')->prefix('/towns/')->required()->maxLength(140),
            Select::make('county')->options(County::options())->required(),
            Toggle::make('is_visible')->label('Shown on the site')->default(true),
            TextInput::make('wikidata')->label('Wikidata id')->maxLength(20)->placeholder('Q1018553')
                ->helperText('Its picture on Wikidata becomes the page picture while there is no photo of its own.'),
            TextInput::make('latitude')->numeric()->required()->helperText('Town center, e.g. 30.3935'),
            TextInput::make('longitude')->numeric()->required()->helperText('Town center, e.g. -86.4958'),
            Select::make('area_ids')->label('Areas')->multiple()->columnSpanFull()
                ->options(fn (): array => Area::query()->orderBy('position')->pluck('name', 'id')->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('county')->formatStateUsing(fn (County $state): string => $state->label())->sortable(),
                TextColumn::make('areas.name')->label('Areas')->badge(),
                IconColumn::make('is_visible')->label('Shown')->boolean(),
            ])
            ->filters([
                SelectFilter::make('county')->options(County::options()),
                SelectFilter::make('areas')->relationship('areas', 'name')->label('Area'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTowns::route('/'),
            'create' => CreateTown::route('/create'),
            'edit' => EditTown::route('/{record}/edit'),
        ];
    }
}
