<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\NewsletterIssues\Pages;

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Actions\NewsletterIssue\PauseIssueAction;
use App\Actions\NewsletterIssue\ResumeIssueAction;
use App\Actions\NewsletterIssue\SaveIssueAction;
use App\Actions\NewsletterIssue\SendTestAction;
use App\Actions\NewsletterIssue\StopIssueAction;
use App\Enums\IssueStatus;
use App\Filament\Admin\Resources\NewsletterIssues\NewsletterIssueResource;
use App\Filament\Forms\MediaPicker;
use App\Models\NewsletterIssue;
use App\Models\User;
use App\Repositories\AreaRepository;
use App\Repositories\NewsletterIssueRepository;
use App\Services\Newsletter\NewsletterWeek;
use App\Support\ValidationErrors;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property NewsletterIssue $record
 */
final class EditNewsletterIssue extends EditRecord
{
    protected static string $resource = NewsletterIssueResource::class;

    public function getTitle(): string
    {
        return 'Issue for Thursday, '.$this->record->sends_on->format('F j, Y');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pause')->label('Pause this week')->icon(Heroicon::OutlinedPause)->color('warning')
                ->visible(fn (): bool => $this->record->status === IssueStatus::Built)
                ->action(fn (PauseIssueAction $pause) => $this->run(fn () => $pause->execute($this->record), "Paused. This week's issue won't go out until you resume it.")),
            Action::make('resume')->label('Resume')->icon(Heroicon::OutlinedPlay)
                ->visible(fn (): bool => $this->record->status === IssueStatus::Paused)
                ->action(fn (ResumeIssueAction $resume) => $this->run(fn () => $resume->execute($this->record), $this->record->send_started_at === null
                    ? 'Resumed. It goes out at the send time.'
                    : "Resumed. It goes on within a minute with the readers who haven't had it.")),
            Action::make('stop')->label('Stop sending')->icon(Heroicon::OutlinedStop)->color('danger')
                ->visible(fn (): bool => $this->record->status === IssueStatus::Sending)
                ->requiresConfirmation()
                ->modalHeading('Stop sending this issue?')
                ->modalDescription('Readers who already got it keep it. Nobody else gets it this week, and it cannot be restarted.')
                ->modalSubmitActionLabel('Stop sending')
                ->action(fn (StopIssueAction $stop) => $this->run(fn () => $stop->execute($this->record), 'Stopped. No more copies go out.')),
            Action::make('rebuild')->label(fn (): string => $this->record->built_at === null ? 'Build now' : 'Rebuild')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(fn (): bool => ! $this->record->status->isClosed())
                ->requiresConfirmation()
                ->modalDescription('Picks the events, places and things to do again from what is listed now. Your notes, pins and subject stay.')
                ->action(fn (BuildIssueAction $build) => $this->run(fn () => $build->execute(NewsletterWeek::forDate($this->record->sends_on)), 'Rebuilt with what is listed now.')),
            Action::make('test')->label('Send me a test')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                ->action(fn (SendTestAction $send) => $this->sendTest($send)),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->visible(fn (): bool => ! $this->record->status->isClosed());
    }

    /**
     * The issue's notes, photos and pins, plus the preview's areas (the
     * first area alone to start).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['note_media_id'] = $this->record->note_media_id === null ? null : (string) $this->record->note_media_id;
        $data['areas'] = [];

        foreach (app(NewsletterIssueRepository::class)->areaRows($this->record) as $row) {
            $data['areas'][$row->area_id] = [
                'note_html' => $row->note_html,
                'note_media_id' => $row->note_media_id === null ? null : (string) $row->note_media_id,
                'pinned_place_id' => $row->pinned_place_id,
            ];
        }

        $data['preview_home'] = app(AreaRepository::class)->ordered()->first()?->id;
        $data['preview_extras'] = [];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var NewsletterIssue $record */
        $data['note_media_id'] = MediaPicker::idOf($data['note_media_id'] ?? null);

        foreach (is_array($data['areas'] ?? null) ? $data['areas'] : [] as $areaId => $values) {
            $data['areas'][$areaId]['note_media_id'] = MediaPicker::idOf(is_array($values) ? ($values['note_media_id'] ?? null) : null);
        }

        try {
            return app(SaveIssueAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        } catch (DomainException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw new Halt;
        }
    }

    /**
     * Runs a state change, tells the owner, and re-reads the issue.
     *
     * @param  callable(): mixed  $change
     */
    private function run(callable $change, string $done): void
    {
        try {
            $change();
        } catch (DomainException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        } finally {
            $this->record->refresh();
        }

        Notification::make()->success()->title($done)->send();
    }

    private function sendTest(SendTestAction $send): void
    {
        $areas = app(AreaRepository::class);
        $home = is_numeric($this->data['preview_home'] ?? null) ? $areas->find((int) $this->data['preview_home']) : null;
        $home ??= $areas->ordered()->first();
        $extras = $this->data['preview_extras'] ?? [];
        $user = auth()->user();

        if ($home === null || ! $user instanceof User) {
            return;
        }

        $extraAreas = $areas->findMany(array_values(array_diff(array_map(intval(...), array_filter(is_array($extras) ? $extras : [], is_numeric(...))), [$home->id])));
        $send->execute($this->record, $home, $extraAreas, $user->email);

        Notification::make()->success()->title("Test sent to {$user->email}")->send();
    }
}
