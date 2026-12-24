<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BeachAccessPoints;

use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Filament\Admin\Resources\BeachAccessPoints\Pages\CreateBeachAccessPoint;
use App\Filament\Admin\Resources\BeachAccessPoints\Pages\EditBeachAccessPoint;
use App\Filament\Admin\Resources\BeachAccessPoints\Pages\ListBeachAccessPoints;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Beach accesses: the imported and owner-added access points shown on the
 * beach maps. Saves through SaveAccessPointAction, which locks what the
 * owner changes on an imported point.
 */
final class BeachAccessPointResource extends Resource
{
    public const string NOTHING_TO_FLAG = 'OK';

    protected static ?string $model = BeachAccessPoint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Beaches';

    protected static ?string $navigationLabel = 'Beach accesses';

    protected static ?string $modelLabel = 'beach access';

    protected static ?int $navigationSort = 41;

    /**
     * How the dashboard names each field the owner can lock.
     */
    public const array FIELD_LABELS = [
        'name' => 'name',
        'beach_id' => 'beach',
        'address' => 'address',
        'access_number' => 'number',
        'has_parking' => 'parking',
        'parking_fee' => 'parking fee',
        'has_restrooms' => 'restrooms',
        'has_showers' => 'showers',
        'has_walkover' => 'walkover',
        'is_ada' => 'wheelchair access',
        'has_lifeguard' => 'lifeguard',
        'allows_dogs' => 'dogs',
        'parking_spaces' => 'parking spaces',
    ];

    private const array AMENITY_LABELS = [
        'has_parking' => 'Parking',
        'parking_fee' => 'Parking fee',
        'parking_spaces' => 'Parking spaces',
        'has_restrooms' => 'Restrooms',
        'has_showers' => 'Showers',
        'has_walkover' => 'Dune walkover',
        'is_ada' => 'Wheelchair access',
        'has_lifeguard' => 'Lifeguard',
        'allows_dogs' => 'Dogs allowed',
    ];

    public static function form(Schema $schema): Schema
    {
        $amenities = [];

        foreach (self::AMENITY_LABELS as $field => $label) {
            $amenities[] = $field === 'parking_spaces'
                ? TextInput::make($field)->label($label)->integer()->minValue(0)->maxValue(65535)
                : Select::make($field)->label($label)->boolean('Yes', 'No', 'Unknown');
        }

        $placeable = fn (?BeachAccessPoint $record): bool => $record === null || $record->source === AccessPointSource::Owner;

        return $schema->columns(1)->components([
            TextEntry::make('import')->hiddenLabel()
                ->visible(fn (?BeachAccessPoint $record): bool => $record !== null && $record->source !== AccessPointSource::Owner)
                ->state(fn (?BeachAccessPoint $record): ?string => $record === null ? null : self::importLine($record)),
            Section::make('Access point')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(160),
                Select::make('beach_id')->label('Beach')->searchable()->placeholder('Not assigned')
                    ->options(fn (): array => Beach::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('Empty: the beach whose radius it falls in.'),
                TextInput::make('access_number')->label('Number')->maxLength(16),
                TextInput::make('address')->maxLength(255),
                Select::make('county')->options(County::options())->required()->visible($placeable),
                TextInput::make('latitude')->numeric()->required()->visible($placeable),
                TextInput::make('longitude')->numeric()->required()->visible($placeable),
                Toggle::make('is_visible')->label('Shown on the site')->default(true),
            ]),
            Section::make('Amenities')->columns(3)->schema($amenities),
        ]);
    }

    public static function table(Table $table): Table
    {
        return self::columns($table->defaultSort('name')->modifyQueryUsing(fn (Builder $query): Builder => $query->with('duplicateOf')))
            ->filters([
                SelectFilter::make('beach')->relationship('beach', 'name')->searchable(),
                Filter::make('unassigned')->label('Not assigned')->query(fn (Builder $query): Builder => $query->whereNull('beach_id')),
                SelectFilter::make('source')->options(AccessPointSource::options()),
                SelectFilter::make('county')->options(County::options()),
                TernaryFilter::make('is_visible')->label('Shown'),
                Filter::make('missing')->label('Missing from source')->query(fn (Builder $query): Builder => $query->whereNotNull('missing_since')),
            ])
            ->recordActions([EditAction::make()]);
    }

    /**
     * The columns shared with the beach's access point list.
     */
    public static function columns(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable()
                ->description(fn (BeachAccessPoint $record): ?string => $record->access_number === null ? null : '#'.$record->access_number),
            TextColumn::make('beach.name')->label('Beach')->placeholder('Not assigned')->sortable()
                ->badge(fn (BeachAccessPoint $record): bool => $record->beach_id === null)
                ->color(fn (BeachAccessPoint $record): ?string => $record->beach_id === null ? 'warning' : null),
            TextColumn::make('county')->formatStateUsing(fn (County $state): string => $state->label())->sortable(),
            TextColumn::make('source')->formatStateUsing(fn (AccessPointSource $state): string => $state->label()),
            // A clickable row makes every cell a link: an empty cell would be a link without a name.
            self::amenityColumn('has_parking', 'Parking'),
            self::amenityColumn('has_restrooms', 'Restrooms'),
            IconColumn::make('is_visible')->label('Shown')->boolean(),
            TextColumn::make('attention')->label('Attention')->badge()
                ->color(fn (string $state): string => $state === self::NOTHING_TO_FLAG ? 'gray' : 'danger')
                ->state(fn (BeachAccessPoint $record): array => array_values(array_filter([
                    $record->missing_since === null ? null : 'Missing from source',
                    $record->duplicateOf === null ? null : 'Duplicate of '.$record->duplicateOf->name,
                ])) ?: [self::NOTHING_TO_FLAG]),
        ]);
    }

    /**
     * Yes, no or unknown, as an icon: a clickable row makes every cell a link,
     * so no cell may be empty, and Filament's grey placeholder text fails
     * WCAG AA contrast.
     */
    private static function amenityColumn(string $name, string $label): IconColumn
    {
        return IconColumn::make($name)->label($label)
            ->state(fn (BeachAccessPoint $record): string => match ($record->{$name}) {
                true => 'yes',
                false => 'no',
                default => 'unknown',
            })
            ->icon(fn (string $state): Heroicon => match ($state) {
                'yes' => Heroicon::OutlinedCheckCircle,
                'no' => Heroicon::OutlinedXCircle,
                default => Heroicon::OutlinedQuestionMarkCircle,
            })
            ->color(fn (string $state): string => match ($state) {
                'yes' => 'success',
                'no' => 'danger',
                default => 'gray',
            })
            ->tooltip(fn (string $state): string => ucfirst($state));
    }

    public static function importLine(BeachAccessPoint $record): string
    {
        $line = "Imported from {$record->source->label()} ({$record->external_id}).";
        $locked = array_map(fn (string $field): string => self::FIELD_LABELS[$field] ?? $field, $record->locked_fields ?? []);

        if ($locked === []) {
            return $line.' The import keeps it up to date.';
        }

        $last = array_pop($locked);
        $fields = $locked === [] ? $last : implode(', ', $locked).' and '.$last;

        return "{$line} Your changes to {$fields} are kept.";
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBeachAccessPoints::route('/'),
            'create' => CreateBeachAccessPoint::route('/create'),
            'edit' => EditBeachAccessPoint::route('/{record}/edit'),
        ];
    }
}
