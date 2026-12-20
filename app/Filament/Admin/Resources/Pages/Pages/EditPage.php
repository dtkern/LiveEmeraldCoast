<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Pages\Pages;

use App\Actions\Page\DeletePageAction;
use App\Actions\Page\PublishPageAction;
use App\Actions\Page\SavePageAction;
use App\Actions\Page\UnpublishPageAction;
use App\Enums\PageKind;
use App\Filament\Admin\Resources\Pages\PageResource;
use App\Filament\Admin\Resources\Pages\Schemas\SectionBlocks;
use App\Models\Page;
use App\Services\Content\PagePreviewUrl;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The page editor with Preview (signed, new tab), Publish / Unpublish (each
 * saves the form first) and Delete (not the home page). Every write goes
 * through the page Actions.
 *
 * @property Page $record
 */
final class EditPage extends EditRecord
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Preview')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->url(fn (): string => PagePreviewUrl::for($this->record), shouldOpenInNewTab: true),
            Action::make('publish')
                ->label('Publish')
                ->icon(Heroicon::OutlinedGlobeAlt)
                ->visible(fn (): bool => ! $this->record->isPublished())
                ->action(function (): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    app(PublishPageAction::class)->execute($this->record);
                    Notification::make()->success()->title('Published.')->send();
                }),
            Action::make('unpublish')
                ->label('Unpublish')
                ->color('gray')
                ->visible(fn (): bool => $this->record->isPublished())
                ->requiresConfirmation()
                ->action(function (): void {
                    app(UnpublishPageAction::class)->execute($this->record);
                    Notification::make()->success()->title('The page is a draft again.')->send();
                }),
            Action::make('delete')
                ->label('Delete')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record->kind !== PageKind::Home)
                ->action(function (): void {
                    app(DeletePageAction::class)->execute($this->record);
                    Notification::make()->success()->title('Page deleted.')->send();
                    $this->redirect(PageResource::getUrl('index'));
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['sections'] = SectionBlocks::toBuilderState(is_array($data['sections'] ?? null) ? $data['sections'] : []);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Page $record */
        try {
            return app(SavePageAction::class)->execute($record, [
                ...$data,
                'sections' => SectionBlocks::toSections($data['sections'] ?? []),
            ]);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }

    protected function afterSave(): void
    {
        $this->fillForm();
    }
}
