<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\NewsletterIssues\Schemas;

use App\Enums\IssueStatus;
use App\Filament\Forms\MediaPicker;
use App\Models\Area;
use App\Models\NewsletterIssue;
use App\Repositories\AreaRepository;
use App\Repositories\NewsletterDeliveryRepository;
use App\Repositories\PlaceRepository;
use App\Services\Newsletter\IssuePreviewUrl;
use App\Services\Newsletter\NewsletterWeek;
use App\Services\Settings\Settings;
use Carbon\CarbonInterface;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * An issue's page: the preview (home area plus extras, in a frame), the
 * notes and subject, one section per area (note, photo, pinned place) and,
 * once it goes out, its numbers. Everything is read-only once the issue is
 * sending or over.
 */
final class NewsletterIssueForm
{
    /** The rich-text buttons a note may use. */
    private const array NOTE_TOOLBAR = [['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']];

    public static function configure(Schema $schema): Schema
    {
        $areas = app(AreaRepository::class)->ordered();
        $options = $areas->pluck('name', 'id')->all();

        return $schema->columns(1)->components([
            Section::make('Preview')->columns(2)->schema([
                TextEntry::make('build_state')->hiddenLabel()->columnSpanFull()
                    ->state(fn (?NewsletterIssue $record): string => self::buildState($record)),
                Select::make('preview_home')->label('Home area')->options($options)->selectablePlaceholder(false)->live()->dehydrated(false),
                CheckboxList::make('preview_extras')->label('Add extra areas')->options($options)->columns(2)->live()->dehydrated(false),
                ViewField::make('preview_frame')->hiddenLabel()->columnSpanFull()->dehydrated(false)
                    ->view('filament.forms.newsletter-preview')
                    ->viewData(fn (Get $get, ?NewsletterIssue $record): array => ['url' => self::previewUrl($record, $get('preview_home'), $get('preview_extras'))]),
            ]),
            Section::make('Notes and subject')->schema([
                RichEditor::make('note_html')->label('Note for everyone')->toolbarButtons(self::NOTE_TOOLBAR)
                    ->helperText('Shown at the top of every edition, under "From the editor". Leave empty in a week with nothing to say.')
                    ->disabled(self::locked(...)),
                MediaPicker::make('note_media_id')->label('Photo for the note')->disabled(self::locked(...)),
                TextInput::make('subject_override')->label('Subject (optional)')->maxLength(150)
                    ->helperText("Leave empty for the automatic subject. {area} becomes the reader's home area.")
                    ->disabled(self::locked(...)),
            ]),
            ...$areas->map(fn (Area $area): Section => self::areaSection($area))->all(),
            Section::make('Numbers')
                ->visible(fn (?NewsletterIssue $record): bool => in_array($record?->status, [IssueStatus::Sending, IssueStatus::Sent, IssueStatus::Stopped], true))
                ->schema([
                    ViewField::make('numbers')->hiddenLabel()->dehydrated(false)
                        ->view('filament.forms.newsletter-numbers')
                        ->viewData(fn (?NewsletterIssue $record): array => ['stats' => $record === null ? null : app(NewsletterDeliveryRepository::class)->stats($record)]),
                ]),
        ]);
    }

    private static function areaSection(Area $area): Section
    {
        $key = "areas.{$area->id}";

        return Section::make($area->name)->collapsible()->schema([
            RichEditor::make("{$key}.note_html")->label("Note for {$area->name}")->toolbarButtons(self::NOTE_TOOLBAR)
                ->helperText("Shown only to readers whose home area is {$area->name}; others who add it see it in its own block.")
                ->disabled(self::locked(...)),
            MediaPicker::make("{$key}.note_media_id")->label('Photo for the note')->disabled(self::locked(...)),
            Select::make("{$key}.pinned_place_id")->label('Pin a place to try')->searchable()
                ->helperText('Takes the first spot among the places to try this week.')
                ->getSearchResultsUsing(fn (string $search): array => app(PlaceRepository::class)->searchListedInTowns(app(AreaRepository::class)->townIdsOf($area), $search, 50))
                ->getOptionLabelUsing(fn (mixed $value): ?string => is_numeric($value) ? app(PlaceRepository::class)->findListed((int) $value)?->name : null)
                ->disabled(self::locked(...)),
        ]);
    }

    private static function locked(?NewsletterIssue $record): bool
    {
        return $record?->status->isClosed() ?? false;
    }

    /**
     * Where the issue stands: "Sent Thu 6:14 am", "Sending since …",
     * "Skipped: …", "Built Wed 12:00 pm", or when it will build.
     */
    public static function buildState(?NewsletterIssue $record): string
    {
        $timezone = (string) config('lec.display_timezone');
        $at = fn (?CarbonInterface $moment): string => $moment?->setTimezone($timezone)->format('D g:i a') ?? '';

        $state = match ($record?->status) {
            IssueStatus::Sending => 'Sending since '.$at($record->send_started_at),
            IssueStatus::Sent => 'Sent '.$at($record->sent_at),
            IssueStatus::Stopped => 'Stopped part way. Nobody else gets it this week.',
            IssueStatus::Skipped => 'Skipped: '.($record->skip_reason ?? 'not sent'),
            IssueStatus::Paused => $record->send_started_at !== null ? 'Paused part way. Resume to send it to the readers who have not had it.' : null,
            default => null,
        };

        if ($state !== null) {
            return $state;
        }

        if ($record?->built_at !== null) {
            return 'Built '.$record->built_at->setTimezone($timezone)->format('D g:i a');
        }

        $buildTime = (string) app(Settings::class)->get('newsletter.build_time');
        $at = $record === null ? null : NewsletterWeek::forDate($record->sends_on)->buildAt($buildTime)->setTimezone($timezone);

        return 'Not built yet. It builds Wednesday at '.($at?->format('g:i a') ?? $buildTime).'.';
    }

    private static function previewUrl(?NewsletterIssue $record, mixed $home, mixed $extras): ?string
    {
        $area = is_numeric($home) ? app(AreaRepository::class)->find((int) $home) : null;

        if ($record === null || $area === null) {
            return null;
        }

        $extraIds = array_values(array_map(intval(...), array_filter(is_array($extras) ? $extras : [], is_numeric(...))));

        return IssuePreviewUrl::for($record, $area, array_values(array_diff($extraIds, [$area->id])));
    }
}
