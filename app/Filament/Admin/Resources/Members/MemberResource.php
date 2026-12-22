<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Members;

use App\Actions\User\SetMemberTrustAction;
use App\Filament\Admin\Resources\Members\Pages\ListMembers;
use App\Models\User;
use App\Repositories\UserRepository;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The people with a member account (everyone but the owner). The owner
 * marks a member trusted here: their events and photos then go live
 * without review.
 */
final class MemberResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'members';

    protected static ?string $modelLabel = 'member';

    protected static ?string $navigationLabel = 'Members';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Members';

    protected static ?int $navigationSort = 10;

    /**
     * @return Builder<User>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(UserRepository::class)->membersQuery();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Display name')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable(),
                IconColumn::make('email_verified_at')->label('Verified')->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null),
                IconColumn::make('is_trusted')->label('Trusted')->boolean(),
                TextColumn::make('submitted_events_count')->label('Events')->counts('submittedEvents')->sortable(),
                TextColumn::make('gallery_photos_count')->label('Photos')->counts('galleryPhotos')->sortable(),
                TextColumn::make('created_at')->label('Joined')->date()->sortable(),
            ])
            ->recordActions([
                Action::make('trust')
                    ->label('Mark as trusted')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->color('gray')
                    ->visible(fn (User $record): bool => ! $record->is_trusted)
                    ->action(function (User $record): void {
                        app(SetMemberTrustAction::class)->execute($record, true);
                        Notification::make()->title("{$record->name} is now trusted: their submissions go live without review.")->success()->send();
                    }),
                Action::make('untrust')
                    ->label('Remove trust')
                    ->icon(Heroicon::OutlinedShieldExclamation)
                    ->color('gray')
                    ->visible(fn (User $record): bool => $record->is_trusted)
                    ->action(function (User $record): void {
                        app(SetMemberTrustAction::class)->execute($record, false);
                        Notification::make()->title("{$record->name}'s submissions go to review again.")->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
        ];
    }
}
