<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Events;

use App\Actions\Event\ApproveEventAction;
use App\Actions\Event\RejectEventAction;
use App\Actions\Event\SaveEventAction;
use App\Enums\EventOrigin;
use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Enums\ReviewStatus;
use App\Filament\Admin\Resources\Events\Pages\CreateEvent;
use App\Filament\Admin\Resources\Events\Pages\EditEvent;
use App\Filament\Admin\Resources\Events\Pages\ListEvents;
use App\Filament\Forms\MediaPicker;
use App\Filament\Forms\SeoFieldset;
use App\Models\Event;
use App\Repositories\EventRepository;
use App\Support\EventTimes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every event on the site: imported, shared by members, or the owner's.
 * The owner adds events, corrects imported ones (what they change is
 * locked against the next import), hides them and settles duplicates.
 * Saves through SaveEventAction.
 */
final class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static ?string $recordTitleAttribute = 'title';

    /** The title names records in messages; the dashboard has no global search. */
    protected static bool $isGloballySearchable = false;

    protected static ?string $navigationLabel = 'Events';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 30;

    public static function getNavigationBadge(): ?string
    {
        $pending = app(EventRepository::class)->pendingCount();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        $zone = EventTimes::zone();

        return $schema->columns(1)->components([
            Section::make('Event')->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
                Toggle::make('is_all_day')->label('All day')->live()->columnSpanFull(),
                DateTimePicker::make('starts_at')->label('Starts')->required()->seconds(false)->timezone($zone),
                DateTimePicker::make('ends_at')->label('Ends')->seconds(false)->timezone($zone)->afterOrEqual('starts_at')
                    ->helperText('Empty: 2 hours after the start (an all-day event: the end of its day).'),
                Select::make('status')->options(collect(EventStatus::cases())->mapWithKeys(fn (EventStatus $s): array => [$s->value => $s->label()])->all())
                    ->default(EventStatus::Scheduled->value)->selectablePlaceholder(false),
                TextInput::make('price_text')->label('Price')->maxLength(80)->placeholder('Free, $25, $15–$40'),
            ]),
            Section::make('Place')->columns(2)->schema([
                TextInput::make('venue_name')->label('Venue')->maxLength(160),
                TextInput::make('address')->maxLength(255),
                Select::make('town_id')->label('Town')->required()->searchable()
                    ->relationship('town', 'name', fn (Builder $query) => $query->where('is_visible', true)->orderBy('name')),
                TextInput::make('latitude')->numeric()->helperText('Empty: the town\'s center'),
                TextInput::make('longitude')->numeric()->helperText('Empty: the town\'s center'),
            ]),
            Section::make('Details')->columns(2)->schema([
                TextInput::make('url')->label('Link')->maxLength(500)->placeholder('https://…')->rule(fn (): \Closure => SaveEventAction::webLinkRule()),
                MediaPicker::make('image_media_id')->label('Picture'),
                TextInput::make('image_url')->label('Picture from the source')->disabled()->dehydrated(false)
                    ->visible(fn (?Event $record): bool => $record?->image_url !== null),
                Textarea::make('description')->rows(6)->maxLength(5000)->columnSpanFull(),
                Toggle::make('is_visible')->label('Shown on the site')->default(true),
                Select::make('duplicate_of_id')->label('Duplicate of')->searchable()
                    ->helperText('The same event listed by another source: only that one is shown. Empty: not a duplicate.')
                    ->getSearchResultsUsing(fn (string $search, ?Event $record): array => app(EventRepository::class)->searchUpcoming($search, $record?->id))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => is_numeric($value) ? app(EventRepository::class)->choiceLabelOf((int) $value) : null),
            ]),
            SeoFieldset::make()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['town', 'duplicateOf']))
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->limit(60),
                TextColumn::make('starts_at')->label('When')->sortable()
                    ->formatStateUsing(fn (Event $record): string => EventTimes::label($record)),
                TextColumn::make('town.name')->label('Town'),
                TextColumn::make('origin')->label('Origin')->badge()
                    ->getStateUsing(fn (Event $record): string => EventOrigin::of($record)->label())
                    ->color('gray'),
                TextColumn::make('attention')->label('Attention')->badge()
                    ->getStateUsing(fn (Event $record): string => self::attentionOf($record))
                    ->color(fn (string $state): string => $state === 'OK' ? 'gray' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('origin')
                    ->options(collect(EventOrigin::cases())->mapWithKeys(fn (EventOrigin $o): array => [$o->value => $o->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        EventOrigin::Imported->value => $query->whereNotNull('import_source'),
                        EventOrigin::Member->value => $query->whereNull('import_source')->whereNotNull('submitted_by_id'),
                        EventOrigin::Owner->value => $query->whereNull('import_source')->whereNull('submitted_by_id'),
                        default => $query,
                    }),
                SelectFilter::make('import_source')->label('Source')
                    ->options(collect(ImportSource::cases())->mapWithKeys(fn (ImportSource $s): array => [$s->value => $s->label()])->all()),
                SelectFilter::make('town_id')->label('Town')->relationship('town', 'name')->searchable(),
            ])
            ->recordActions([self::approveAction(), self::rejectAction(), EditAction::make()]);
    }

    /**
     * Approve a member's event that waits for review (ApproveEventAction).
     */
    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Event $record): bool => $record->review_status === ReviewStatus::Pending)
            ->action(function (Event $record): void {
                app(ApproveEventAction::class)->execute($record);
                Notification::make()->title('Approved. The member hears that it is live.')->success()->send();
            });
    }

    /**
     * Decline a member's event that waits for review, with an optional note
     * the member reads (RejectEventAction).
     */
    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Don\'t approve')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Event $record): bool => $record->review_status === ReviewStatus::Pending)
            ->schema([
                Textarea::make('note')->label('Note to the member (optional)')->rows(3)->maxLength(RejectEventAction::NOTE_MAX),
            ])
            ->action(function (Event $record, array $data): void {
                app(RejectEventAction::class)->execute($record, is_string($data['note'] ?? null) ? $data['note'] : null);
                Notification::make()->title('Not approved. The member has been told.')->success()->send();
            });
    }

    /**
     * The first thing about the event the owner should know, else "OK".
     */
    public static function attentionOf(Event $event): string
    {
        return match (true) {
            $event->review_status === ReviewStatus::Pending,
            $event->review_status === ReviewStatus::Rejected,
            $event->review_status === ReviewStatus::Removed => $event->review_status->label(),
            $event->status !== EventStatus::Scheduled => $event->status->label(),
            $event->duplicate_of_id !== null => 'Duplicate of '.($event->duplicateOf->title ?? 'another event'),
            ! $event->is_visible => 'Hidden',
            $event->missing_since !== null => 'Missing from source',
            default => 'OK',
        };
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
