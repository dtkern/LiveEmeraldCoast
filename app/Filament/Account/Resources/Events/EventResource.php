<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\Events;

use App\Actions\Event\WithdrawEventAction;
use App\Enums\ReviewStatus;
use App\Filament\Account\Resources\Events\Pages\CreateEvent;
use App\Filament\Account\Resources\Events\Pages\EditEvent;
use App\Filament\Account\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\User;
use App\Repositories\EventRepository;
use App\Repositories\TownRepository;
use App\Services\Media\MediaUploader;
use App\Support\EventTimes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "My events": the events a member shared, and the form to share one.
 * Every query is the signed-in member's own, so another member's event is
 * a 404. An event can be changed while it waits or was not approved; an
 * approved one is shown read-only. Saves through the member Actions.
 */
final class EventResource extends Resource
{
    /** Where a photo waits on the local disk until the Action has its bytes. */
    public const string UPLOAD_DIRECTORY = 'member-uploads';

    protected static ?string $model = Event::class;

    protected static ?string $slug = 'events';

    protected static ?string $recordTitleAttribute = 'title';

    protected static bool $isGloballySearchable = false;

    protected static ?string $navigationLabel = 'My events';

    protected static ?string $modelLabel = 'event';

    protected static ?string $pluralModelLabel = 'My events';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 10;

    /**
     * @return Builder<Event>
     */
    public static function getEloquentQuery(): Builder
    {
        $id = auth()->id();

        return app(EventRepository::class)->submittedByQuery(is_numeric($id) ? (int) $id : null);
    }

    public static function isEditable(?Event $event): bool
    {
        return $event === null || in_array($event->review_status, [ReviewStatus::Pending, ReviewStatus::Rejected], true);
    }

    public static function form(Schema $schema): Schema
    {
        $today = now()->setTimezone(EventTimes::zone())->format('Y-m-d');

        /*
         * The date and time pickers hold coast wall-clock values: UTC on the
         * picker turns off the panel's time zone conversion.
         */

        return $schema->columns(1)->disabled(fn (?Event $record): bool => ! self::isEditable($record))->components([
            Section::make('The event')->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                DatePicker::make('date')->label('Date')->required()->timezone('UTC')->minDate($today),
                Toggle::make('is_all_day')->label('All day')->live()->inline(false),
                TimePicker::make('start_time')->label('Start time')->seconds(false)->timezone('UTC')
                    ->required(fn (Get $get): bool => ! $get('is_all_day'))->hidden(fn (Get $get): bool => (bool) $get('is_all_day')),
                DatePicker::make('end_date')->label('End date')->timezone('UTC')->afterOrEqual('date')->helperText('For an event over several days.'),
                TimePicker::make('end_time')->label('End time')->seconds(false)->timezone('UTC')->hidden(fn (Get $get): bool => (bool) $get('is_all_day')),
            ]),
            Section::make('Where')->columns(2)->schema([
                TextInput::make('venue_name')->label('Venue')->required()->maxLength(160),
                TextInput::make('address')->label('Address')->maxLength(255),
                Select::make('town_id')->label('Town')->required()->searchable()
                    ->options(fn (): array => app(TownRepository::class)->allVisible()->pluck('name', 'id')->all()),
            ]),
            Section::make('Details')->schema([
                Textarea::make('description')->label('Description')->required()->rows(6)->maxLength(5000),
                FileUpload::make('photo')->label('Photo')->image()->disk('local')->directory(self::UPLOAD_DIRECTORY)->visibility('private')->preventFilePathTampering()
                    ->maxSize(MediaUploader::MAX_MEGABYTES * 1024)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->helperText('JPG, PNG or WebP, up to 12 MB. You took it, or may share it: it is credited to your display name.'),
                TextInput::make('url')->label('Link')->url()->maxLength(500)->placeholder('https://…')->helperText('A page with tickets or details.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->emptyStateHeading('You have not shared an event yet')
            ->columns([
                TextColumn::make('title')->label('Title')->limit(60),
                TextColumn::make('starts_at')->label('When')->formatStateUsing(fn (Event $record): string => EventTimes::label($record)),
                TextColumn::make('review_status')->label('Status')->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state === ReviewStatus::Approved ? 'Live' : $state->label())
                    ->color(fn (ReviewStatus $state): string => match ($state) {
                        ReviewStatus::Approved => 'success',
                        ReviewStatus::Pending => 'warning',
                        default => 'gray',
                    })
                    ->url(fn (Event $record): ?string => $record->review_status === ReviewStatus::Approved ? route('events.show', $record->slug) : null, shouldOpenInNewTab: true),
                TextColumn::make('review_note')->label('Note from the editor')->wrap()->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make()->label(fn (Event $record): string => self::isEditable($record) ? 'Edit' : 'View')
                    ->icon(fn (Event $record): Heroicon => self::isEditable($record) ? Heroicon::OutlinedPencilSquare : Heroicon::OutlinedEye),
                self::withdrawAction(),
            ]);
    }

    public static function withdrawAction(): Action
    {
        return Action::make('withdraw')
            ->label('Withdraw')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Event $record): bool => $record->review_status === ReviewStatus::Pending)
            ->requiresConfirmation()
            ->modalDescription('The event is deleted and the editor will not review it.')
            ->action(function (Event $record): void {
                /** @var User $member */
                $member = auth()->user();
                app(WithdrawEventAction::class)->execute($member, $record);
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvents::route('/'),
            'create' => CreateEvent::route('/create'),
            'edit' => EditEvent::route('/{record}/edit'),
        ];
    }
}
