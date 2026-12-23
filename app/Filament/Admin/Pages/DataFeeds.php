<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Data\SourceStatus;
use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Jobs\RunImportJob;
use App\Services\Budget\MonthlyBudget;
use App\Services\Settings\Settings;
use App\Services\Sources\Google\GooglePlacesClient;
use App\Services\Sources\SourceHealth;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\ArrayRecord;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Data feeds: each outside source with its last successful run and what
 * went wrong (spec 6.2), and "Run now" to queue an import by hand.
 */
final class DataFeeds extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $navigationLabel = 'Data feeds';

    protected static ?string $title = 'Data feeds';

    protected static ?string $slug = 'data-feeds';

    protected static ?int $navigationSort = 80;

    public static function getNavigationBadge(): ?string
    {
        $stale = app(SourceHealth::class)->staleCount();

        return $stale > 0 ? (string) $stale : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    /** "Google Places: off", or its calls this month against the cap. */
    public function getSubheading(): string
    {
        $google = app(GooglePlacesClient::class);

        if (! $google->isOn()) {
            return 'Google Places: off';
        }

        $cap = (int) app(Settings::class)->get('google_places.monthly_cap');
        $used = min(app(MonthlyBudget::class)->used(GooglePlacesClient::BUDGET_KEY), $cap);

        return "Google Places: on, {$used} of {$cap} calls this month";
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $timezone = (string) config('lec.display_timezone');

        return $table
            ->records(fn (SourceHealth $health): array => collect($health->all())
                ->mapWithKeys(fn (SourceStatus $status): array => [$status->source->value => self::row($status, $timezone)])
                ->all())
            ->paginated(false)
            ->columns([
                TextColumn::make('label')->label('Source')->description(fn (array $record): string => $record['credit']),
                TextColumn::make('last_success')->label('Last success')
                    ->description(fn (array $record): ?string => $record['last_success_ago'])
                    ->placeholder('Never'),
                TextColumn::make('last_run')->label('Last run')
                    ->badge()
                    ->color(fn (array $record): string => $record['last_run_color'])
                    ->description(fn (array $record): ?string => $record['last_run_counts'])
                    ->placeholder('Never'),
                TextColumn::make('problem')->label('Problem')->color('danger')->wrap()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('runNow')
                    ->label('Run now')
                    ->icon(Heroicon::OutlinedPlay)
                    ->action(function (array $record): void {
                        RunImportJob::dispatch(ImportSource::from($record[ArrayRecord::getKeyName()]));

                        Notification::make()->title('Queued. Refresh in a minute.')->success()->send();
                    }),
            ]);
    }

    /**
     * @return array<string, string|null>
     */
    private static function row(SourceStatus $status, string $timezone): array
    {
        $run = $status->lastRun;

        return [
            ArrayRecord::getKeyName() => $status->source->value,
            'label' => $status->source->label(),
            'credit' => $status->source->credit(),
            'last_success' => $status->lastSuccessAt?->timezone($timezone)->format('M j, g:i a'),
            'last_success_ago' => $status->lastSuccessAt?->diffForHumans(),
            'last_run' => $run?->status->label(),
            'last_run_color' => $run?->status->color() ?? 'gray',
            'last_run_counts' => $run?->status === ImportRunStatus::Succeeded
                ? "{$run->created} new, {$run->updated} updated, {$run->hidden} hidden, {$run->unchanged} unchanged"
                : null,
            'problem' => $status->problem,
        ];
    }
}
