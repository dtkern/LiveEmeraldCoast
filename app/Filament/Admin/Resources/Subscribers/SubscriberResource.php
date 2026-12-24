<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Subscribers;

use App\Enums\SubscriberStatus;
use App\Enums\SuppressionReason;
use App\Filament\Admin\Resources\Subscribers\Pages\ListSubscribers;
use App\Models\Area;
use App\Models\Subscriber;
use App\Repositories\AreaRepository;
use App\Repositories\SubscriberRepository;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The newsletter's subscribers, list only: they sign up (and confirm,
 * unsubscribe) on the site; SES reports suppress dead and complaining
 * addresses, with the reason shown.
 */
final class SubscriberResource extends Resource
{
    protected static ?string $model = Subscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|\UnitEnum|null $navigationGroup = 'Newsletter';

    protected static ?string $navigationLabel = 'Subscribers';

    protected static ?int $navigationSort = 75;

    /**
     * @return Builder<Subscriber>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(SubscriberRepository::class)->query()->with(['homeArea', 'extraAreas']);
    }

    public static function table(Table $table): Table
    {
        $timezone = (string) config('lec.display_timezone');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label('Email')->searchable()->sortable(),
                TextColumn::make('homeArea.name')->label('Home area'),
                TextColumn::make('extra_areas')->label('Extra areas')->placeholder('—')
                    ->getStateUsing(fn (Subscriber $record): ?string => $record->extraAreas->isEmpty() ? null : $record->extraAreas->map(fn (Area $area): string => $area->name)->implode(', ')),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (SubscriberStatus $state): string => $state->label())
                    ->color(fn (SubscriberStatus $state): string => match ($state) {
                        SubscriberStatus::Confirmed => 'success',
                        SubscriberStatus::Pending => 'warning',
                        SubscriberStatus::Unsubscribed => 'gray',
                        SubscriberStatus::Suppressed => 'danger',
                    }),
                TextColumn::make('suppressed_reason')->label('Reason')->placeholder('—')
                    ->formatStateUsing(fn (?SuppressionReason $state): string => $state?->label() ?? '—'),
                TextColumn::make('created_at')->label('Signed up')->date('M j, Y', $timezone)->sortable(),
                TextColumn::make('confirmed_at')->label('Confirmed')->date('M j, Y', $timezone)->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(SubscriberStatus::options()),
                SelectFilter::make('home_area_id')->label('Home area')
                    ->options(fn (): array => app(AreaRepository::class)->ordered()->pluck('name', 'id')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscribers::route('/'),
        ];
    }
}
