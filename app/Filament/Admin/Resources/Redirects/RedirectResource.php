<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Redirects;

use App\Filament\Admin\Resources\Redirects\Pages\CreateRedirect;
use App\Filament\Admin\Resources\Redirects\Pages\EditRedirect;
use App\Filament\Admin\Resources\Redirects\Pages\ListRedirects;
use App\Models\Redirect;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Old addresses sent elsewhere. A redirect applies only where the site
 * would otherwise show "page not found".
 */
final class RedirectResource extends Resource
{
    protected static ?string $model = Redirect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnRight;

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 90;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('from_path')->label('Old address')->required()->maxLength(255)->placeholder('/old-page')
                    ->helperText('The path only, starting with /. It applies only when no page answers at this address.'),
                TextInput::make('to_url')->label('New address')->required()->maxLength(500)->placeholder('/new-page or https://…'),
                Select::make('status_code')->label('Kind')->required()->default(301)->selectablePlaceholder(false)->options([
                    301 => 'Permanent (301): the page moved for good',
                    302 => 'Temporary (302): it will come back',
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('from_path')
            ->columns([
                TextColumn::make('from_path')->label('Old address')->searchable()->sortable(),
                TextColumn::make('to_url')->label('New address')->searchable()->limit(60),
                TextColumn::make('status_code')->label('Kind')->badge(),
                TextColumn::make('hits')->label('Uses')->sortable(),
                TextColumn::make('last_hit_at')->label('Last used')->since()->sortable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRedirects::route('/'),
            'create' => CreateRedirect::route('/create'),
            'edit' => EditRedirect::route('/{record}/edit'),
        ];
    }
}
