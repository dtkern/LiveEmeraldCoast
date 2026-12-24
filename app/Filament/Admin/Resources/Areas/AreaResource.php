<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Areas;

use App\Filament\Admin\Resources\Areas\Pages\CreateArea;
use App\Filament\Admin\Resources\Areas\Pages\EditArea;
use App\Filament\Admin\Resources\Areas\Pages\ListAreas;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Town;
use App\Repositories\AreaRepository;
use App\Repositories\BeachRepository;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Areas of interest: name, address, order and the towns they group.
 */
final class AreaResource extends Resource
{
    protected static ?string $model = Area::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 31;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('slug')->label('Address')->prefix('/areas/')->required()->maxLength(140),
            TextInput::make('position')->label('Order')->numeric()->minValue(0)->default(0),
            Textarea::make('description')->maxLength(2000)->rows(3)->columnSpanFull(),
            Select::make('town_ids')->label('Towns')->multiple()->columnSpanFull()
                ->options(fn (): array => Town::query()->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('newsletter_beach_id')->label('Beach for the newsletter outlook')->columnSpanFull()
                ->options(fn (?Area $record): array => $record === null ? [] : app(BeachRepository::class)
                    ->visibleInTowns(app(AreaRepository::class)->townIdsOf($record), 500)
                    ->mapWithKeys(fn (Beach $beach): array => [$beach->id => $beach->name])->all())
                ->helperText('Empty: the area\'s first beach with weather data.')
                ->hiddenOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->columns([
                TextColumn::make('position')->label('#'),
                TextColumn::make('name')->searchable(),
                TextColumn::make('towns_count')->counts('towns')->label('Towns'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAreas::route('/'),
            'create' => CreateArea::route('/create'),
            'edit' => EditArea::route('/{record}/edit'),
        ];
    }
}
