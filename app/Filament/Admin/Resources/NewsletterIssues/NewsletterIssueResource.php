<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\NewsletterIssues;

use App\Enums\IssueStatus;
use App\Filament\Admin\Resources\NewsletterIssues\Pages\EditNewsletterIssue;
use App\Filament\Admin\Resources\NewsletterIssues\Pages\ListNewsletterIssues;
use App\Filament\Admin\Resources\NewsletterIssues\Schemas\NewsletterIssueForm;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The weekly newsletter issues: each week's notes, pinned places, preview,
 * pause and stop, and its numbers once sent. Issues build and send on their
 * own (NewsletterTick); the owner plans a week ahead only to write into it.
 */
final class NewsletterIssueResource extends Resource
{
    protected static ?string $model = NewsletterIssue::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|\UnitEnum|null $navigationGroup = 'Newsletter';

    protected static ?string $navigationLabel = 'Issues';

    protected static ?string $modelLabel = 'issue';

    protected static ?string $pluralModelLabel = 'issues';

    protected static ?int $navigationSort = 74;

    /**
     * @return Builder<NewsletterIssue>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(NewsletterIssueRepository::class)->listQuery();
    }

    public static function form(Schema $schema): Schema
    {
        return NewsletterIssueForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sends_on')->label('Thursday')->date('D, M j, Y'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (IssueStatus $state): string => $state->label())
                    ->color(fn (IssueStatus $state): string => match ($state) {
                        IssueStatus::Built, IssueStatus::Sent => 'success',
                        IssueStatus::Sending => 'info',
                        IssueStatus::Paused, IssueStatus::Stopped => 'warning',
                        IssueStatus::Skipped => 'danger',
                        IssueStatus::Draft => 'gray',
                    }),
                TextColumn::make('sent')->label('Sent')->getStateUsing(fn (NewsletterIssue $record): int => (int) $record->sent_count),
                TextColumn::make('opened')->label('Opened')->getStateUsing(fn (NewsletterIssue $record): string => '~'.(int) $record->opened_count),
                TextColumn::make('clicked')->label('Clicked')->getStateUsing(fn (NewsletterIssue $record): int => (int) $record->clicked_count),
                TextColumn::make('unsubscribed')->label('Unsubscribed')->getStateUsing(fn (NewsletterIssue $record): int => (int) $record->unsubscribed_count),
                TextColumn::make('bounced')->label('Bounced')->getStateUsing(fn (NewsletterIssue $record): int => (int) $record->bounced_count),
            ])
            ->recordActions([EditAction::make()->label('Open')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsletterIssues::route('/'),
            'edit' => EditNewsletterIssue::route('/{record}/edit'),
        ];
    }
}
