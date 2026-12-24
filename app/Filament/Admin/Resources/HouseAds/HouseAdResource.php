<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\HouseAds;

use App\Actions\HouseAd\SaveHouseAdAction;
use App\Enums\AdSlot;
use App\Filament\Admin\Resources\HouseAds\Pages\CreateHouseAd;
use App\Filament\Admin\Resources\HouseAds\Pages\EditHouseAd;
use App\Filament\Admin\Resources\HouseAds\Pages\ListHouseAds;
use App\Filament\Forms\MediaPicker;
use App\Models\Area;
use App\Models\HouseAd;
use App\Repositories\AreaRepository;
use App\Repositories\HouseAdRepository;
use App\Repositories\MediaRepository;
use App\Support\AdCategories;
use App\Support\SafeLink;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The owner's own ads: sponsored cards rotated in every slot no one has
 * bought. As many as the owner likes, at no cost.
 */
final class HouseAdResource extends Resource
{
    protected static ?string $model = HouseAd::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = 'Ads';

    protected static ?string $navigationLabel = 'Own ads';

    protected static ?string $modelLabel = 'own ad';

    protected static ?string $pluralModelLabel = 'own ads';

    protected static ?int $navigationSort = 70;

    /**
     * @return Builder<HouseAd>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(HouseAdRepository::class)->query()->with('media');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('The card')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->label('Name')->required()->maxLength(120)->columnSpanFull()
                    ->helperText('Only for you, to find it in the list. Visitors never see it.'),
                TextInput::make('headline')->required()->maxLength(60)->live(debounce: 500)->columnSpanFull(),
                TextInput::make('body')->label('Text')->required()->maxLength(140)->live(debounce: 500)->columnSpanFull(),
                TextInput::make('button_label')->label('Button label')->required()->maxLength(24)->live(debounce: 500),
                TextInput::make('url')->label('Link')->required()->maxLength(500)->placeholder('https://…')->live(debounce: 500),
                MediaPicker::make('media_id')->label('Photo')->required()->live()->columnSpanFull(),
                ViewField::make('preview')
                    ->label('Preview')
                    ->view('filament.forms.house-ad-preview')
                    ->dehydrated(false)
                    ->columnSpanFull()
                    ->viewData(fn (Get $get): array => ['preview' => self::preview($get)]),
            ]),
            Section::make('Where and when')->columnSpan(1)->schema([
                CheckboxList::make('slots')->label('Slots')->required()->options(AdSlot::options())->live(),
                Select::make('area_ids')->label('Areas')->multiple()
                    ->options(fn (): array => app(AreaRepository::class)->ordered()->pluck('name', 'id')->all())
                    ->helperText('Leave empty to show it in every area.'),
                Select::make('categories')->label('Category pages')->multiple()
                    ->options(AdCategories::options())
                    ->visible(fn (Get $get): bool => in_array(AdSlot::CategorySponsor->value, (array) $get('slots'), true))
                    ->helperText('Leave empty to show it on every category page.'),
                DatePicker::make('starts_on')->label('First day'),
                DatePicker::make('ends_on')->label('Last day')->afterOrEqual('starts_on'),
                Toggle::make('is_active')->label('Active')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('thumbnail')->label('Photo')
                    ->getStateUsing(fn (HouseAd $record): string => $record->media->url(480))->imageHeight(40)
                    ->extraImgAttributes(fn (HouseAd $record): array => ['alt' => "Photo of {$record->name}"]),
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('headline')->label('Headline')->searchable()->limit(50),
                TextColumn::make('slots')->label('Slots')->badge()
                    ->getStateUsing(fn (HouseAd $record): array => $record->slots->map(fn (AdSlot $slot): string => $slot->label())->all()),
                TextColumn::make('areas')->label('Areas')
                    ->getStateUsing(fn (HouseAd $record): string => self::areasLine($record)),
                TextColumn::make('categories')->label('Category pages')
                    ->getStateUsing(fn (HouseAd $record): string => self::categoriesLine($record)),
                TextColumn::make('runs')->label('Runs')
                    ->getStateUsing(fn (HouseAd $record): string => self::runsLine($record)),
                ToggleColumn::make('is_active')->label('Active')
                    ->updateStateUsing(function (HouseAd $record, bool $state): bool {
                        app(SaveHouseAdAction::class)->execute($record, ['is_active' => $state]);

                        return $state;
                    }),
            ])
            ->recordActions([EditAction::make()]);
    }

    /**
     * The card the form's state makes (unsaved) and, for a photo still being
     * uploaded, its temporary address; null until the form has a photo, a
     * headline and a button label.
     *
     * @return array{ad: HouseAd, image_url: string|null}|null
     */
    public static function preview(Get $get): ?array
    {
        $state = $get('media_id');
        $upload = collect(is_array($state) ? $state : [$state])->first(fn (mixed $file): bool => $file instanceof TemporaryUploadedFile);
        $media = app(MediaRepository::class)->find(MediaPicker::idOf($state));
        $headline = trim((string) $get('headline'));
        $button = trim((string) $get('button_label'));

        if (($media === null && $upload === null) || $headline === '' || $button === '') {
            return null;
        }

        $ad = new HouseAd([
            'headline' => $headline,
            'body' => trim((string) $get('body')),
            'button_label' => $button,
            'url' => SafeLink::web($get('url')) ?? '#',
        ]);

        if ($media !== null) {
            return ['ad' => $ad->setRelation('media', $media), 'image_url' => null];
        }

        /** @var TemporaryUploadedFile $upload */
        return ['ad' => $ad, 'image_url' => $upload->temporaryUrl()];
    }

    /**
     * "All areas", or the names of the areas the ad is limited to.
     */
    /** The category pages a category sponsor ad shows on, "All" when not limited. */
    public static function categoriesLine(HouseAd $ad): string
    {
        $labels = AdCategories::options();

        return ($ad->categories ?? []) === []
            ? 'All'
            : implode(', ', array_values(array_filter(array_map(fn (string $key): ?string => $labels[$key] ?? null, $ad->categories ?? []))));
    }

    public static function areasLine(HouseAd $ad): string
    {
        if (($ad->area_ids ?? []) === []) {
            return 'All areas';
        }

        /** @var array<int, string> $names */
        $names = once(fn (): array => app(AreaRepository::class)->ordered()->mapWithKeys(fn (Area $area): array => [$area->id => $area->name])->all());

        return implode(', ', array_values(array_filter(array_map(fn (int $id): ?string => $names[$id] ?? null, $ad->area_ids ?? []))));
    }

    /**
     * "Always", "From Jan 5", "Until Feb 1" or "Jan 5 – Feb 1".
     */
    public static function runsLine(HouseAd $ad): string
    {
        return match (true) {
            $ad->starts_on !== null && $ad->ends_on !== null => $ad->starts_on->format('M j').' – '.$ad->ends_on->format('M j'),
            $ad->starts_on !== null => 'From '.$ad->starts_on->format('M j'),
            $ad->ends_on !== null => 'Until '.$ad->ends_on->format('M j'),
            default => 'Always',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHouseAds::route('/'),
            'create' => CreateHouseAd::route('/create'),
            'edit' => EditHouseAd::route('/{record}/edit'),
        ];
    }
}
