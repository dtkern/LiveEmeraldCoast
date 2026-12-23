<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Activities;

use App\Actions\Activity\SaveActivityAction;
use App\Enums\ActivityCategory;
use App\Filament\Admin\Resources\Activities\Pages\EditActivity;
use App\Filament\Admin\Resources\Activities\Pages\ListActivities;
use App\Filament\Forms\SeoFieldset;
use App\Models\Activity;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * The partners' activities. They come only from imports; the owner
 * retitles, recategorizes, moves or hides them (what they change is
 * locked against the next import). Saves through SaveActivityAction.
 */
final class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $recordTitleAttribute = 'title';

    /** The title labels records in messages; the dashboard has no global search. */
    protected static bool $isGloballySearchable = false;

    protected static ?string $navigationLabel = 'Activities';

    protected static string|UnitEnum|null $navigationGroup = 'Guide';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 33;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Activity')->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                Select::make('category')->required()->selectablePlaceholder(false)
                    ->options(collect(ActivityCategory::cases())->mapWithKeys(fn (ActivityCategory $c): array => [$c->value => $c->label()])->all()),
                Select::make('town_id')->label('Town')->required()->searchable()
                    ->relationship('town', 'name', fn (Builder $query) => $query->where('is_visible', true)->orderBy('name')),
                Textarea::make('summary')->rows(6)->maxLength(SaveActivityAction::SUMMARY_MAX)->columnSpanFull(),
                Toggle::make('is_visible')->label('Shown on the site'),
                TextInput::make('booking_url')->label('Booking link')->disabled()->dehydrated(false)->columnSpanFull(),
            ]),
            SeoFieldset::make()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('rating', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('town'))
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->limit(60),
                TextColumn::make('category')->formatStateUsing(fn (ActivityCategory $state): string => $state->label()),
                TextColumn::make('town.name')->label('Town'),
                TextColumn::make('rating')->sortable(),
                TextColumn::make('price_from')->label('From')->sortable()
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '—' : '$'.rtrim(rtrim(number_format((float) $state, 2), '0'), '.')),
                TextColumn::make('attention')->label('Attention')->badge()
                    ->getStateUsing(fn (Activity $record): string => self::attentionOf($record))
                    ->color(fn (string $state): string => $state === 'OK' ? 'gray' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->options(collect(ActivityCategory::cases())->mapWithKeys(fn (ActivityCategory $c): array => [$c->value => $c->label()])->all()),
                SelectFilter::make('town_id')->label('Town')->relationship('town', 'name')->searchable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    /**
     * The first thing about the activity the owner should know, else "OK".
     */
    public static function attentionOf(Activity $activity): string
    {
        return match (true) {
            $activity->missing_since !== null => 'Missing from '.$activity->source->label(),
            ! $activity->is_visible => 'Hidden',
            default => 'OK',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'edit' => EditActivity::route('/{record}/edit'),
        ];
    }
}
